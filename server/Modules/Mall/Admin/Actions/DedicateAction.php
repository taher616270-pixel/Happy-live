<?php

namespace Modules\Mall\Admin\Actions;

use Carbon\Carbon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;
use App\Facades\CustomNotification;
use Encore\Admin\Actions\RowAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Modules\Mall\Enums\SubTypeMessagesType;
use App\Services\UserCounterServices;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * Not mounted on any grid: DedicateWareController:178 is the only reference and
 * it is commented out. It stays reachable through laravel-admin's
 * _handle_action_ endpoint, which instantiates whatever class the client names,
 * so it is fixed with the screens it is a copy of rather than left as the next
 * place this defect comes back from.
 */
class DedicateAction extends RowAction
{
    use AnnouncesAfterCommit;

    public $name = 'Dedicate';

    public function handle(Model $model, Request $request)
    {
        // owner 2026-11-05: the grant goes to the small id (users.id) typed in the ID field, never to a shown number
        $userId = \App\Support\Ids::one($request->user_id);
        $user = $userId === null ? null : User::query()->find($userId);
        if (!$user) {
            return $this->response()->error(__('mall::dashboard.userNotFound'))->refresh();
        }
        if ($model->getTable() === 'wares') {   // a product of the catalogue (the bag's model, which the base does not name)
            // the product as it is now: one deleted since the grid was drawn is not found
            $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find((int) $model->getKey());
            // the same rule as WareDedicateAction (owner decision 2026-11-04): a product switched off is dedicated like a prize; a prize-only or VIP-owned
            // one, and a kind the store does not offer, are not
            if (! $ware || ! in_array((int) $ware->get_type, [4, 6], true) || ! \Modules\Mall\Services\StoreTypes::isOffered((int) $ware->type)) {
                return $this->response()->error(__('mall::dashboard.wareNotFound'))->refresh();
            }
            // #420/#425: the operator types the days (1 or more) or leaves them empty
            // for the product's own duration - never 0, never open-ended.
            try {
                $grantDays = \App\Support\DayCount::adminDays($request->days, \Modules\Mall\Support\PackDuration::wareDays($ware));
            } catch (\App\Exceptions\InvalidDurationException $e) {
                return $this->response()->error(__(\App\Support\DayCount::isBlank($request->days) ? 'mall::dashboard.wareHasNoDuration' : 'mall::dashboard.adminDaysInvalid'))->refresh();
            }
            // One writer for every grant of an item (UserCommon::addWareToUser, #465): a pack the user holds is extended
            // under lock (a second press no longer writes a second row, two writers no longer overwrite each other).
            $held = Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->first();
            $heldExpire = $held && $held->expire !== null ? (int) $held->expire : null;
            if ($held && ($heldExpire === 0 || ($heldExpire !== null && $heldExpire > now()->timestamp && $ware->expire == 0))) {
                return $this->response()->error(__('mall::dashboard.chickTaken'))->refresh();
            }
            $extended = $held && ($heldExpire === null || $heldExpire > now()->timestamp);

            if (! app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, $grantDays, null, 'dash-dedicate', 0,
                \Modules\Mall\Services\Wear\WearService::startingAttributes((int) $grantDays, true, (int) $ware->type))) {
                return $this->response()->error(__('mall::dashboard.error'));
            }
            (new UserCounterServices)->eventUser($user,'mybag',1);

            if ($extended) {
                return $this->response()->success(__('mall::dashboard.successful'));   // extending a pack announced nothing before either
            }
            // Was the statement before the return, inside the try{} whose catch
            // answers the operator. app(\Modules\Mall\Services\PackNotifier::class)->wareVip() ends in a
            // Firebase POST, so a dead FCM host reported a pack row that had
            // been committed as "خطا غير متوقع" -- and a second press writes a
            // second pack row. Ids and scalars only: the closure is serialized.
            $userId = $user->id;
            $days = $grantDays;
            $name = $ware->name;
            $image = $ware->show_img;

            $this->announceAfterCommit('ware grant', ['user_id' => $userId, 'ware_id' => $ware->id], function () use ($userId, $days, $name, $image) {
                $user = User::find($userId);

                if ($user) {
                    app(\Modules\Mall\Services\PackNotifier::class)->wareVip($user, $days, $name, $image);
                }
            });

            return $this->response()->success(__('mall::dashboard.successful'));
        }
        elseif ($model->getTable() === 'o_vips') {   // a VIP level (the VIP feature's model, which the bag does not name)
            return \App\Support\FeatureCalls::call('vip.dedicate_level', null, $model, $request, $user)
                ?? $this->response()->error(__('mall::dashboard.error'))->refresh();
        } else {
            return $this->response()->error(__('mall::dashboard.error'))->refresh();
        }
    }

    public function form()
    {
        $this->integer('days', 'days')->rules(['nullable', 'integer', 'min:1', 'max:' . \App\Support\DayCount::maxDays()]);
        $this->integer('user_id', __('ID'))->rules(['required', 'integer', 'min:1']);

    //      // Use 'saving' to set data before save
    // $form->saving(function ($form) {
    //     $enableIsTrue = config('your_config_file.enable_is_true');
    //     $form->model()->is_is_true = $enableIsTrue;
    // });

    // // Use 'saved' to perform actions after saving
    // $this->saved(function ($form) {
    //     // Example action after save
    //     admin_toastr('Saved successfully!', 'success');
    // });
    }
    // $form = new Form(new Reward());

}
