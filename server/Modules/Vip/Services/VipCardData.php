<?php

namespace Modules\Vip\Services;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vip\Entities\OVip;
use stdClass;

/**
 * The VIP card data the API resources show next to a user (the VIP tier, its icon, the coloured-name ware...), moved out of
 * CalcsTrait unchanged (W6 U5). Common::ovip_center / wareUserVip ... forward here through the 'vip.*' FeatureCalls the VIP
 * provider registers; a base without VIP answers their documented defaults (an empty object, 0, '' or an empty collection).
 * DRAFT moved mechanically for the VIP owner to take over.
 */
final class VipCardData
{
    /** the store's ware of a VIP level and type, kept a minute (the store answers through the membership_ware part) */
    private static function cachedWares($cacheKey, $vip, $type)
    {
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 60, fn () => \App\Support\UserPayload::value(null, 'membership_ware', $vip->level, null, ['type' => $type]));
    }


    //مركز الأعضاء

    public static function ovip_center($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $uvip = $user->UserVip;
        if (!$uvip) return new stdClass();
        $vip = OVip::query()->find($uvip->vip_id);
        if (!$vip) return new stdClass();
        $vipIcon = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, 10);
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);
        $color    = app(\Modules\Vip\Contracts\VipWares::class)->hasColorInPack($user->id, 21, true);

        return [
            'id'        => 1,
            'level'     => $vip->level ?? 0,
            'name'      => $vip->name ?? '',
            'price'     => $vip->price ?? 0,
            'img_old'     => $vip->img ?? '',
            'img'     => $vipIcon->show_img ?? '',
            'image'     => $vip->image ?? '',
            'image_from_wares'     => $vipIcon->show_img ?? '',
            'expire'    => $vip->expire ?? 0,
            'ware_id' => $vipIcon?->id ?? 0,
            'color' =>  $color ?? '',
            'vip_upload_gif' => \Modules\Vip\Support\Privileges\PrivilegeKinds::levelCarries($vip, 'vip_upload_gif'),
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? self::wareUserVip($user->id, 18, 'color') : null),
        ];
    }

    public static function ovip_center_v2($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }

        $vip = $user->UserVip?->OVip;
        if (!$vip) return new stdClass();

        $cacheKey = "ware_{$vip->level}_{10}";
        $vipIcon = self::cachedWares($cacheKey, $vip, 10);
        //        $vipIcon = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, 10);
        $hasColor = app(\Modules\Vip\Support\Privileges\PrivilegeReader::class)->has(self::readerUser($user), 18);
        return [
            'id'        => 1,
            'level'     => $vip->level ?? 0,
            'name'      => $vip->name ?? '',
            'price'     => $vip->price ?? 0,
            'img_old'     => $vip->img ?? '',
            'img'     => $vipIcon->show_img ?? '',
            'image'     => $vip->image ?? '',
            'image_from_wares'     => $vipIcon->show_img ?? '',
            'expire'    => $vip->expire ?? 0,
            'ware_id' => $vipIcon?->id ?? 0,
            'color' => '',
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? self::wareUserVipV2($user, 18, 'color') : null),
        ];
    }

    public static function ovip_center_rank($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return 0;
        $uvip = $user?->UserVip;
        if (!$uvip) return new stdClass();

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return new stdClass();
        $vipIcon = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, 12);

        return $vip->level;
        // [
        // 'id'        => 1,
        // 'level'     => $vip->level?? 0,
        // 'name'      => $vip->name?? '',
        // 'price'     => $vip->price ??0,
        // 'image'     => $vip->image??'',
        // 'image_from_wares'     => $vipIcon->show_img??'',
        // 'expire'    => $vip->expire??0
        // ];

    }


    public static function ovip_center_rank_img($user_id)
    {
        if (is_object($user_id)) {
            if (isset($user_id->userId)) {
                $user_id = $user_id->userId;
            } else {
                return '';
            }
        }
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return '';
        $vipIcon = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, 10);

        // return $vip->level;
        // [
        return @$vipIcon->show_img ?? '';
        // [
        // 'id'        => 1,
        // 'level'     => $vip->level?? 0,
        // 'name'      => $vip->name?? '',
        // 'price'     => $vip->price ??0,
        // 'image'     => $vip->image??'',
        // 'image_from_wares'     => $vipIcon->show_img??'',
        // 'expire'    => $vip->expire??0
        // ];

    }

    public static function ovip_center_rank_img_v2($user_id)
    {
        if (is_object($user_id)) {
            if (isset($user_id->userId)) {
                $user = User::query()->find($user_id->userId);
            } elseif ($user_id instanceof User) {
                $user = $user_id;
            } elseif ($user_id instanceof JsonResource) {
                $user = $user_id->resource;
            } else {
                return '';
            }
        } elseif (is_numeric($user_id)) {
            $user = User::query()->find((int)$user_id);
        } else {
            return '';
        }

        if (!$user) return '';

        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = $uvip->OVip;

        if (!$vip) return '';

        $type = 10;

        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        if (!$ware) return '';

        $value = optional($ware)->show_img;

        return ($value === 'NULL' || $value === null) ? '' : $value;
    }



    /** a user as the privilege reader takes him: the callers pass a User, an id, or a resource wrapping the user (the cards do) */
    private static function readerUser(mixed $user): User|int|string|null
    {
        if ($user instanceof \Illuminate\Http\Resources\Json\JsonResource) {
            $user = $user->resource;
        }
        if (is_object($user) && ! $user instanceof User) {
            $user = $user->id ?? null;
        }

        return $user instanceof User || is_int($user) || is_string($user) ? $user : null;
    }

    /** the coloured name's colour from the one reader */
    private static function privilegeColor(mixed $user): string
    {
        return app(\Modules\Vip\Support\Privileges\PrivilegeReader::class)->color(self::readerUser($user), 18);
    }

    public static function wareUserVip($user_id, $type, $item, $isLatest = false)
    {
        // the coloured name's colour is the VIP privilege's own (#1309), whatever ware the level has: one source for every screen
        if ((int) $type === 18 && $item === 'color') {
            return self::privilegeColor($user_id);
        }

        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return  '';
        $ware = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, $type);
        $value = optional($ware)->{$item};
        return ($value === 'NULL' || $value === null) ? '' : $value;
    }


    public static function wareUserVipV2($user_id, $type, $item, $isLatest = false)
    {
        if ((int) $type === 18 && $item === 'color') {
            $color = self::privilegeColor($user_id);

            return $color === '' ? null : $color;
        }

        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return null;
        } else {
            $user = $user_id;
        }
        $uvip = $user?->UserVip;
        if (!$uvip) return null;

        $vip = $uvip->OVip;

        if (!$vip) return null;
        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        $value = optional($ware)->{$item};
        return ($value === 'NULL' || $value === null || $value === '') ? null : $value;
    }

    public static function wareUserVipColorV2($user_id, $type)
    {
        if ((int) $type === 18) {
            return self::privilegeColor($user_id);
        }

        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return  '';
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = $uvip->OVip;

        if (!$vip) return '';
        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        if (!$ware) return '';

        $value = optional($ware)->color;

        return ($value === 'NULL' || $value === null) ? '' : $value;
    }
}
