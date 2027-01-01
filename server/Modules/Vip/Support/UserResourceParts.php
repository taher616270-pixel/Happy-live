<?php

namespace Modules\Vip\Support;

use App\Models\User;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Support\Privileges\PrivilegeReader;
use App\Support\UserPayload;

/** The VIP keys of the user answers (me, the user cards V1/V2, the found user): the base resources built them themselves; same values, no VIP keys without this feature. */
final class UserResourceParts
{
    private const WORN_DEFAULT = ['vip_img' => '', 'colored_name' => ''];

    /**
     * The flags on the user cards: one per `card_flag` an installed feature registered with its privilege kind (true when the user holds it).
     * VIP names no other feature's flag: a feature that is not installed registers none and its key is not in the answer. A flag named
     * `vip_*` is VIP's own and sits in the `vip` block ($own = true); the others sit beside it.
     */
    private static function flags(User $user, bool $own = false): array
    {
        $out = [];
        foreach (PrivilegeKinds::cardFlags() as $flag) {
            if (str_starts_with($flag, 'vip_') !== $own) {
                continue;
            }
            $kind = PrivilegeKinds::kindOfCardFlag($flag);
            $out[$flag] = $kind !== null && app(PrivilegeReader::class)->has($user, $kind);
        }

        return $out;
    }

    public static function register(): void
    {
        // the payload keys of the privileges come with their registration (PrivilegeKinds::bindPayloads); VIP writes no privilege number
        UserPayload::register('privileges_preload', 'vip', function (array $userIds): void {
            $reader = app(PrivilegeReader::class);
            if ($reader instanceof \Modules\Vip\Support\Privileges\PreloadsPrivileges) {
                $reader->preload($userIds);
            }
        });
        UserPayload::extend('my_data', 'vip', fn (User $user, $resource): array => [
            'vip' => [
                'id' => $user->UserVip?->id,
                'level' => $user->UserVip?->level,
                'img_old' => $user->UserVip?->OVip->img ?? '',
                ...self::flags($user, true),
                ...UserPayload::value($resource, 'worn_vip', $user, self::WORN_DEFAULT),
            ],
            'image' => @$user->UserVip->OVip->img,
            ...self::flags($user),
        ]);
        UserPayload::extend('user_v1', 'vip', fn (User $user, $resource): array => [
            'vip' => [
                'img_old' => $user->UserVip?->OVip->img ?? '',
                ...UserPayload::value($resource, 'worn_vip', $user, self::WORN_DEFAULT),
            ],
            ...self::flags($user),
        ]);
        UserPayload::extend('user_v2', 'vip', fn (User $user): array => [
            'vip' => @\Modules\Vip\Services\VipCardData::ovip_center_v2($user),
            ...self::flags($user),
        ]);
        UserPayload::extend('user_search_v1', 'vip', fn (User $user): array => [
            'vip' => @\Modules\Vip\Services\VipCardData::ovip_center($user),
            ...self::flags($user),
        ]);
        // the coloured name of the user a push notification is about (the user block of the message)
        UserPayload::extend('notification_user', 'vip', fn (User $user): array => self::flags($user));
        UserPayload::extend('search_user', 'vip', fn (User $user): array => self::flags($user));
    }
}
