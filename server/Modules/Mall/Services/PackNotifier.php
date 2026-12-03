<?php

namespace Modules\Mall\Services;

use App\Helpers\Common;
use App\Models\User;
use App\Services\UserCounterServices;

/**
 * The push and in-app messages of this feature. They lived in the base App\Helpers\CustomNotification; every caller is this
 * feature, so they moved here with their texts, message types and recipients unchanged. The shared senders (charges, multiLang,
 * appNameOrBrand, officialMessagesCounter) stay in the base notification helper.
 */
class PackNotifier
{
    /**
     * The one map from a ware type to the word the "sent you :ware" message uses for it (#697). It used to be a `match` that had 4 as
     * the bubble and 5 as the frame (the other way round: 4 is the avatar frame, 5 the bubble), 11 as the entering effect (it is 6;
     * 12 is the Wabble) and nothing for the speech wave or the profile frame. Every type WearService::WEARABLE can hold has a line here
     * a type not listed gets the generic wording.
     */
    public const MALL_WARE_LABEL = [
        4 => 'mall_ware_frame',
        5 => 'mall_ware_bubble',
        6 => 'mall_ware_entering_effect',
        12 => 'mall_ware_wabble',
        28 => 'mall_ware_profile_frame',
    ];

    public function mallSend($user, $toUser, $type, $bubbleImage)
    {
        $tokens_notification = $toUser?->notification_id;
        $lang = $toUser?->lan ?? 'en';
        $selectedWare = self::MALL_WARE_LABEL[(int) $type] ?? 'mall_ware_any';

        // The recipient's language, not the sender's.
        $wareName = __($selectedWare, [], $lang);

        $body = __('mall::api.gift_aristocracy', [
            'name' => $user->name,
            'ware' => $wareName
        ], $lang);


        $data['image'] = getImagePath($bubbleImage);
        $icon = $data['image'];

        if (!$toUser->is_logout)
            Common::send_firebase_notification($tokens_notification, \App\Helpers\CustomNotification::appNameOrBrand($user->lan), $body, icon: $icon, data: $data, messageType: 'mall-send');
        Common::sendOfficialMessage($toUser->id, $body, '', titleAr: $body, fromUserId: $user->id);
        (new UserCounterServices)->eventUser($toUser, 'official-messages');
        (new UserCounterServices)->eventUser($toUser, 'mall');
    }

    public function wareVip(User $user, $duration, $name, $image)
    {
        $tokens_notification = $user?->notification_id;
        $lang = $user?->lan ?? 'en';
        $body = __('mall::api.wareVips', ['duration' => $duration, 'name' => $name], $lang);

        $data['image'] = getImagePath($image);
        $icon = $data['image'];
        if (!$user->is_logout)
            Common::send_firebase_notification($tokens_notification, \App\Helpers\CustomNotification::appNameOrBrand($user->lan), $body, icon: $icon, data: $data, messageType: 'ware-vip');
        Common::sendOfficialMessage($user->id, $body, '', titleAr: $body);
        (new UserCounterServices)->eventUser($user, 'official-messages');
    }
}
