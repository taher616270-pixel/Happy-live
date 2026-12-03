<?php

namespace Modules\VoiceRooms\Support;

use App\Helpers\Common;
use Illuminate\Support\Carbon;

/**
 * "New rooms" (owner, 2026-11-27): the rooms created in the last week. One setting for every theme and for the panel's own list:
 * `new_room_days` of the Room Settings page, 7 when it is empty, never below 1 or above 30.
 */
final class NewRooms
{
    public const KEY = 'new_room_days';

    public const DEFAULT_DAYS = 7;

    public const MAX_DAYS = 30;

    public static function days(): int
    {
        $raw = Common::getConfig(self::KEY);
        $days = is_numeric($raw) ? (int) $raw : self::DEFAULT_DAYS;

        return max(1, min(self::MAX_DAYS, $days));
    }

    /** A room created at or after this moment is a new room. */
    public static function since(): Carbon
    {
        return Carbon::now()->subDays(self::days());
    }
}
