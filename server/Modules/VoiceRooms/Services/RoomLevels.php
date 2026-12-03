<?php

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Entities\RoomLevelTier;

/** The room ladder, read by the rooms alone. */
class RoomLevels
{
    /** the highest rung whose start is at most $total (the higher level answers when two share an exp), null below the first */
    public static function forTotal(int|float $total): ?RoomLevelTier
    {
        return RoomLevelTier::query()->where('exp', '<=', $total)->orderByDesc('exp')->orderByDesc('level')->limit(1)->first();
    }
}
