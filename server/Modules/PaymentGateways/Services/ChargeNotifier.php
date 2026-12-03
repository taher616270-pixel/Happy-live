<?php

namespace Modules\PaymentGateways\Services;

use App\Helpers\Common;
use App\Models\User;
use App\Services\UserCounterServices;
use Illuminate\Support\Facades\DB;

/**
 * The push and in-app messages of this feature. They lived in the base App\Helpers\CustomNotification; every caller is this
 * feature, so they moved here with their texts, message types and recipients unchanged. The shared senders (charges, multiLang,
 * appNameOrBrand, officialMessagesCounter) stay in the base notification helper.
 */
class ChargeNotifier
{
    public function chargeAction(User $user, $request, $admin = "Admin", $agency = null, $coins = 0)
    {
        $tokens_notification[] = DB::table('users')->where('id', $user->id)->value('notification_id');
        $lang = $user?->lan ?? 'en';
        $name = $agency ? $agency->name : $user->name;

        // Use actual coins if provided, otherwise fallback to request amount
        $displayCoins = $coins ?: $request->amount;

        // Always use 'coins' as unit
        $unit = 'coins';

        $body = __('paymentgateways::api.got_coin', [
            'coins' => $displayCoins,
            'name' => $name,
            'admin' => $admin,
            'unit' => $unit
        ], $lang);
        $data['coins'] = $displayCoins;
        $data['unit'] = $unit;

        if (!$user->is_logout)
            Common::send_firebase_notification($tokens_notification, \App\Helpers\CustomNotification::appNameOrBrand($user->lan), $body, data: $data, messageType: 'charge-action-notifaction');
        Common::sendOfficialMessage($user->id, title: $body, titleAr: $body);
        (new UserCounterServices)->eventUser($user, 'official-messages');
    }
}
