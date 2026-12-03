<?php

namespace Modules\Mall\Support;

use App\Models\User;
use App\Support\UserExtensions;
use WeakMap;

/**
 * The profile frame of a user row (the pack he wears, an admin grant or a purchase, wins; the VIP level's own frame is the fallback): the
 * accessors User.php used to define itself, registered under the same names and with the same bodies.
 */
final class UserProfileFrame
{
    /** @var WeakMap<User, \Illuminate\Database\Eloquent\Model|null> one read per instance, both accessors share it */
    private static ?WeakMap $worn = null;

    public static function register(): void
    {
        UserExtensions::method('getProfileFrame', fn (User $u): ?\Illuminate\Database\Eloquent\Model => $u->getProfileFrameWare(), 'mall');

        UserExtensions::attribute('profile_frame', function (User $u) {
            $ware = self::worn($u);

            return $ware ? $ware->img2 : \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $u, ['type' => 28, 'item' => 'img2', 'isLatest' => true]);
        }, 'mall');

        UserExtensions::attribute('profile_frame_id', function (User $u) {
            $ware = self::worn($u);

            return $ware ? $ware->id : \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $u, ['type' => 28, 'item' => 'id', 'isLatest' => true]);
        }, 'mall');
    }

    private static function worn(User $u): ?\Illuminate\Database\Eloquent\Model
    {
        self::$worn ??= new WeakMap();

        if (! isset(self::$worn[$u])) {
            $ware = $u->getProfileFrameWare();

            // A worn frame with no picture is not a frame: the VIP level's one shows instead, with its own id.
            self::$worn[$u] = [$ware && ! in_array($ware->img2, [null, '', 'NULL'], true) ? $ware : null];
        }

        return self::$worn[$u][0];
    }
}
