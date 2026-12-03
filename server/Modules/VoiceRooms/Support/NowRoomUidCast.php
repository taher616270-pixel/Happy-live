<?php

namespace Modules\VoiceRooms\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * users.now_room_uid holds 0 for "in no room" (the column's default); a user answers null for it, as the User model's own accessor did
 * before the column became the rooms'. Registered on User from the rooms provider (UserExtensions::cast).
 */
final class NowRoomUidCast implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        return $value === 0 ? null : $value;
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return [$key => $value];
    }
}
