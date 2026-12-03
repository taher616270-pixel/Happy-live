<?php

namespace Modules\Mall\Admin\Actions;

use Carbon\Carbon;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Actions\Action;
use Encore\Admin\Actions\RowAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Modules\Mall\Enums\SubTypeMessagesType;
use App\Services\UserCounterServices;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;

class WareDedicateAction extends Action
{
    use AnnouncesAfterCommit;

    public $name;
    protected $selector = '.salary_action';
    public $id;


    public function __construct($id = 0)
    {
        $this->name = __('dedicate');
        $this->id = $id;
        parent::__construct();
    }
    /**
     * _handle_action_ bypasses the permission middleware, so this money/grant
     * action verifies the same capability its page checks (owner 2026-08-29).
     */
    public function authorize($user, $model = null): bool
    {
        return self::mayGrant($user);
    }

    private static function mayGrant($user): bool
    {
        return $user->can('create-gift-from-the-store') || $user->can('*');
    }

    public function handle(Request $request)
    {
                 $countryID = Common::filteredAreaIds();

        // owner 2026-11-27 (tracker 94/125): the grant goes to the number people see in the app (uid, the special id he wears or changed from, letters
        // allowed), never to a users.id: a number that equals another person's users.id names the holder of that number
        $user = \App\Support\Identity\GiftRecipient::find($request->input('user_uid'));
        if ($user && $countryID && ! in_array((int) $user->country_id, array_map('intval', $countryID), true)) {
            $user = null;
        }

        if (!$user) {
            return $this->response()->error(__('mall::dashboard.userNotFound'))->refresh();
        }

        $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find((int) $request->input('id'));
        if (!$ware) {
            return $this->response()->error(__('mall::dashboard.wareNotFound'))->refresh();
        }
        // owner decision 2026-11-04: the admin's gift takes a product that is switched off, as a prize does (switching off hides it from buyers); a deleted
        // product is not found above, and a prize-only or VIP-owned one, and a kind the store does not offer, are still not dedicated
        if (! in_array((int) $ware->get_type, [4, 6], true) || ! \Modules\Mall\Services\StoreTypes::isOffered((int) $ware->type)) {
            return $this->response()->error(__('mall::dashboard.wareNotFound'))->refresh();
        }
        // authorize() and handle() ask the same permission.
        if (! self::mayGrant(Admin::user())) {
            return $this->response()->error(trans('admin.deny'))->refresh();
        }
        // #420/#425: the operator types the days (1 or more) or leaves them empty for
        // the product's own duration - never 0, never open-ended.
        try {
            $grantDays = \App\Support\DayCount::adminDays($request->days, \Modules\Mall\Support\PackDuration::wareDays($ware));
        } catch (\App\Exceptions\InvalidDurationException $e) {
            return $this->response()->error(__(\App\Support\DayCount::isBlank($request->days) ? 'mall::dashboard.wareHasNoDuration' : 'mall::dashboard.adminDaysInvalid'))->refresh();
        }
        // #722: a kind may refuse a gift of its own (its add-on says so).
        $refusal = \Modules\Mall\Services\StoreKindHooks::get($ware->type, 'grantRefusal');
        if ($refusal instanceof \Closure && ($message = $refusal($ware)) !== null) {
            return $this->response()->error($message)->refresh();
        }

        // One writer for every grant of an item (UserCommon::addWareToUser, #465): the pack the user already holds is
        // extended under lock, not duplicated; the admin's own columns go on a NEW pack only.
        if (app(\Modules\Mall\Services\BagDelivery::class)->holdsForGood((int) $user->id, $ware)) {
            return $this->response()->error(__('mall::dashboard.chickTaken'))->refresh();
        }

        // #630: what a new pack starts as is decided by the one writer of is_used, not spelled out here.
        $attributes = ['dash_user_id' => auth()->id()] + \Modules\Mall\Services\Wear\WearService::grantAttributes((int) $ware->type, (int) $grantDays);

        if (! app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, $grantDays, null, 'wares-dash-dedicate', 0, $attributes)) {
            return $this->response()->error(__('mall::dashboard.error'));
        }

        (new UserCounterServices)->eventUser($user, 'mybag', 1);

        // This used to be the statement before the return, inside the try{}
        // above. app(\Modules\Mall\Services\PackNotifier::class)->wareVip() ends in a Firebase POST
        // (Common.php:1316), so a dead FCM host reported a pack row that was
        // already committed as "خطا غير متوقع" -- and pressing dedicate again
        // writes a SECOND pack row for the same ware.
        //
        // Ids and scalars only: the queued closure is serialized.
        $userId = $user->id;
        $recipientName = (string) $user->name;
        $recipientNumber = \App\Support\Identity\UserNumber::hasUid() ? (string) $user->uid : \App\Support\Identity\UserNumber::of($user);
        $days = $grantDays;
        $name = $ware->name;
        $image = $ware->show_img;

        $this->announceAfterCommit('ware grant', ['user_id' => $userId, 'ware_id' => $ware->id], function () use ($userId, $days, $name, $image) {
            $user = User::find($userId);

            if ($user) {
                app(\Modules\Mall\Services\PackNotifier::class)->wareVip($user, $days, $name, $image);
            }
        });

        return $this->response()->success(__('mall::dashboard.successful') . ': ' . $recipientName . ' (' . $recipientNumber . ')');
    }

    public function form()
    {
        $this->hidden('id', __('id'))->attribute('id', 'vid');
        $this->integer('days', __('days'))->rules(['nullable', 'integer', 'min:1', 'max:' . \App\Support\DayCount::maxDays()])->help(__('mall::dashboard.adminDaysHelp'));
        $this->text('user_uid', __('ID'))->rules(['required', 'string', 'max:' . \App\Support\Identity\GiftRecipient::MAX_LENGTH])->help(__('mall::dashboard.giftRecipientHelp'));
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')" class="pnl-btn pnl-btn--sm pnl-btn--secondary salary_action ">' . __('dedicate') . '</a>
<script>
function pu(val) {

  $("#vid").val(val)
}
</script>
';
    }
}
