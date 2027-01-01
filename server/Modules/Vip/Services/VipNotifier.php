<?php

namespace Modules\Vip\Services;

use App\Helpers\Common;
use App\Models\User;
use App\Services\UserCounterServices;

/**
 * The push and in-app message of this feature: a VIP was granted. It lived in the base App\Helpers\CustomNotification; the callers
 * are the VIP grant screens (and the bag's admin grant, which asks for it by FeatureCalls vip.announce_grant), so it moved here with its
 * text, message type and recipient unchanged.
 */
class VipNotifier
{
    public function vips(User $user, $duration, $img)
    {
        $tokens_notification = $user?->notification_id;
        $lang = $user?->lan ?? 'en';
        $vipName = __('vip_aristocracy_name', [], $lang);
        $body = __('vip::api.userVips', ['duration' => $duration, 'vip' => $vipName], $lang);

        $data['image'] = getImagePath($img);
        $icon = $data['image'];
        if (!$user->is_logout)
            Common::send_firebase_notification($tokens_notification, \App\Helpers\CustomNotification::appNameOrBrand($user->lan), $body, icon: $icon, data: $data, messageType: 'vips');
        Common::sendOfficialMessage($user->id, $body, '', titleAr: $body);
        (new UserCounterServices)->eventUser($user, 'official-messages');
    }
}
