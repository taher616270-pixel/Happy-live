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
class HostSalaryNotifier
{
    public function hostSalary($agency, User $invitationUser, float $amount = 0)
    {
        $user = $agency->owner;
        if (!$user) {
            return;
        }
        $tokens_notification[] = DB::table('users')->where('id', $user->id)->value('notification_id');
        $lang = $user?->lan ?? 'en';
        $body = __('paymentgateways::api.host_earning_deposited', ['agency' => $agency->name, 'from' => @$invitationUser->name, 'amount' => $amount], $lang);

        $data = [
            'coins' => $amount,
        ];
        if (!$user->is_logout) {
            Common::send_firebase_notification(
                $tokens_notification,
                \App\Helpers\CustomNotification::appNameOrBrand($user->lan),
                $body,
                data: $data,
                messageType: 'host-salary-notification'
            );
        }
        Common::sendOfficialMessage(
            $user->id,
            title: $body,
            titleAr: $body
        );
        (new UserCounterServices)->eventUser($user, 'official-messages');
    }
}
