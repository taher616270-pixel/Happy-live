<?php

namespace Modules\Vip\Support;

use App\Models\User;
use App\Support\UserExtensions;

/** The vip_data of a user row (the level's name, icons and privileges): User.php used to define it itself; same name, same body. */
final class UserVipData
{
    public static function register(): void
    {
        UserExtensions::attribute('vip_data', function (User $u) {
            $vip = $u->Ovip;
            if (! $vip) {
                return new \stdClass();
            }

            $vipIcon = $vip->wareIcon;
            $hasColor = UserExtensions::hasMethod('hasInPackV2') ? $u->hasInPackV2(18, true) : false;
            $color = UserExtensions::hasMethod('hasColorInPackV2') ? $u->hasColorInPackV2(21, true) : '';

            return [
                'id' => 1,
                'level' => $vip->level ?? 0,
                'name' => $vip->name ?? '',
                'price' => $vip->price ?? 0,
                'img_old' => $vip->img ?? '',
                'img' => $vipIcon->show_img ?? '',
                'image' => $vip->image ?? '',
                'image_from_wares' => $vipIcon->show_img ?? '',
                'expire' => $vip->expire ?? 0,
                'ware_id' => $vipIcon?->id ?? 0,
                'color' => $color ?? '',
                'vip_upload_gif' => \Modules\Vip\Support\Privileges\PrivilegeKinds::levelCarries($vip, 'vip_upload_gif'),
                'colored_name' => (fn ($c) => is_string($c) ? $c : '')($hasColor ? \Modules\Vip\Services\VipCardData::wareUserVipV2($u, 18, 'color') : null),
            ];
        }, 'vip');
    }
}
