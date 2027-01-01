<?php

namespace Modules\Vip\Admin\Actions;

use Modules\Vip\Entities\OVip;
use App\Models\User;
use App\Helpers\Common;
use Encore\Admin\Actions\Action;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Facades\CustomNotification;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;
use Modules\Vip\Helpers\VipCommon;

class VipDedicateAction extends Action
{
    use AnnouncesAfterCommit;

    protected $selector = '.salary_action';
    public $id;

    public function __construct($id = null)
    {
        $this->id = $id;
        parent::__construct();
    }


    /**


     * _handle_action_ bypasses the permission middleware, so this money/grant


     * action verifies the same capability its page checks (owner 2026-08-29).


     */


    public function authorize($user, $model = null): bool


    {


        return $user->can('gift-switch-gift-VIP') || $user->can('*');


    }


    public function handle(Request $request)
    {
        try {
            $countryID = Common::filteredAreaIds();


            // Validate user: the one way is the number people see (letters allowed: a special id), found like the app's recipient lookup (owner 2026-11-29,
            // tracker 144). A posted users.id is never read: a request without a typed number names nobody
            $found = \App\Support\Identity\GiftRecipient::find($request->input('user_uid'));
            $user = $found === null ? null : User::query()
                ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
                ->whereKey($found->id)->first();

            if (!$user) {
                return $this->response()->error(__('vip::dashboard.userNotFound'))->refresh();
            }

            // Get VIP
            // an array id (id[]=1) made find() answer a collection and vipDays() die on it: only a whole number is an id
            $vipId = $request->get('id');
            $vip = (is_int($vipId) || (is_string($vipId) && ctype_digit($vipId))) ? OVip::find((int) $vipId) : null;
            if (!$vip) {
                return $this->response()->error('VIP not found')->refresh();
            }

            // #425/#424: typed days (1 or more) or the VIP level's own duration; a VIP
            // never has none.
            try {
                $vipDays = \App\Support\DayCount::adminDays($request->days, \Modules\Vip\Support\VipDuration::vipDays($vip));
            } catch (\App\Exceptions\InvalidDurationException $e) {
                return $this->response()->error(__(\App\Support\DayCount::isBlank($request->days) ? 'vip::dashboard.vipHasNoDuration' : 'vip::dashboard.adminDaysInvalid'))->refresh();
            }

            // Check admin permissions
            if (!Admin::user()->can('*') && $vipDays > 30) {
                return $this->response()->error(__('vip::dashboard.addAchivement'))->refresh();
            }

            $levelBefore = DB::transactionLevel();
            DB::beginTransaction();

            try {
                if (! VipCommon::createUserVip($vip, $user, $vipDays, Admin::user()->id, '', 1, 0, 0, 'admin-dedicate', sendNotification: 0)) {
                    throw new \RuntimeException('vip not granted');
                }
            } catch (\Throwable $exception) {
                DB::rollBack();

                return $this->response()->error(__('vip::dashboard.error'))->refresh();
            }

            try {
                DB::commit();
            } catch (\Throwable $exception) {
                // commit() is on its own because a throw out of it has two very
                // different meanings. Connection::commit() writes the
                // transaction FIRST and only then runs any DB::afterCommit()
                // callbacks registered inside it -- this call passes
                // sendNotification: 0 so createUserVip() registers none, but
                // other callers of createUserVip() still register the Firebase
                // push there (VipCommon.php:52), and this action's own commit
                // can still throw on its own (deadlock, lost connection). Back
                // at the level we started from means the write went through and
                // only something after it failed; still above it means the
                // commit itself failed and there is no VIP.
                if (DB::transactionLevel() > $levelBefore) {
                    DB::rollBack();

                    return $this->response()->error(__('vip::dashboard.error'))->refresh();
                }

                Log::error('vip grant: the commit-time push failed', [
                    'user_id' => $user->id,
                    'vip_id'  => $vip->id,
                    'error'   => $exception->getMessage(),
                ]);
            }

            // This announcement used to sit inside the try{} whose catch
            // answers the operator, so a dead FCM host reported a VIP that had
            // been granted as "dashboard.error" -- and the operator's next move
            // is to press dedicate again, which ADDS the days a second time.
            // Ids and scalars only: the queued closure is serialized.
            //
            // One grant, one message: createUserVip() is called with
            // sendNotification: 0 above so it does not also announce this, and
            // CustomNotification::sendTranslated() used to fire a second, generic
            // "VIP Assigned" message right after this one -- the recipient got
            // three official messages and three pushes for a single grant.
            // vips() is the one CustomNotification::vips() sends for every VIP
            // grant elsewhere (VipService, DedicateAction), so it is the one
            // kept here too.
            $userId = $user->id;
            $vipId = $vip->id;
            $days = $vipDays;
            $img = $vip->img;

            $this->announceAfterCommit('vip grant', ['user_id' => $userId, 'vip_id' => $vipId], function () use ($userId, $days, $img) {
                $user = User::find($userId);

                if ($user) {
                    app(\Modules\Vip\Services\VipNotifier::class)->vips($user, $days, $img);
                }
            });

            return $this->response()->success(__('vip::dashboard.successful'));
        } catch (\Exception $exception) {
            // No rollBack() here any more. Everything between beginTransaction()
            // and commit() has its own catch above, so by the time this one is
            // reached there is no transaction of this action's to unwind -- and
            // DB::rollBack() with none of its own left unwinds the CALLER's.
            return $this->response()->error(__('vip::dashboard.error'))->refresh();
        }
    }

    public function form()
    {
        $this->hidden('id')->default($this->id);
        $this->integer('days', __('days'))->rules(['nullable', 'integer', 'min:1', 'max:' . \App\Support\DayCount::maxDays()])->help(__('vip::dashboard.adminDaysHelp'));
        $this->text('user_uid', __('user id'))->rules(['required', 'string', 'max:' . \App\Support\Identity\GiftRecipient::MAX_LENGTH]);
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')" class="pnl-btn pnl-btn--sm pnl-btn--secondary salary_action">' . __('dedicate') . '</a>
    <script>
    function pu(val) {
        $("input[name=\'id\']").val(val);
    }
    </script>';
    }
}
