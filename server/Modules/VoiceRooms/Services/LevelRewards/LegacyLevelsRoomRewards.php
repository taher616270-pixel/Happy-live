<?php

namespace Modules\VoiceRooms\Services\LevelRewards;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Entities\RoomLevelRewardInterval;
use Nwidart\Modules\Facades\Module;

/**
 * What the levels said about the room rewards before they came to the rooms, read so a reward is never paid twice:
 *  - a server still on a levels build from before that day pays the room rewards itself (its own listener of rooms.level_up): the rooms then pay nothing;
 *  - an owner the levels already paid for a room interval (winner_level_intervals of a type-3 interval) has taken it, here too.
 */
class LegacyLevelsRoomRewards
{
    /** the listener of rooms.level_up the levels shipped before the rooms paid their own rewards */
    public const LEGACY_LISTENER = 'Modules\\Levels\\Listeners\\RewardRoomLevelWinner';

    private const LEGACY_ROOM_TYPE = 3;

    public function levelsStillPay(): bool
    {
        return Module::has('Levels') && Module::isEnabled('Levels') && class_exists(self::LEGACY_LISTENER);
    }

    /** did the levels pay this owner for a room interval that covers the level (the check their listener made) */
    public function wonCovering(int $userId, int $level): bool
    {
        if (! $this->hasTables()) {
            return false;
        }

        return DB::table('winner_level_intervals as w')
            ->join('level_intervals as i', 'i.id', '=', 'w.level_interval_id')
            ->where('i.type', self::LEGACY_ROOM_TYPE)
            ->where('w.user_id', $userId)
            ->where('w.min', '<=', $level)
            ->where('w.max', '>=', $level)
            ->exists();
    }

    /** did the levels pay this owner for the interval this one was brought from */
    public function taken(int $userId, RoomLevelRewardInterval $interval): bool
    {
        if ($interval->legacy_id === null || ! $this->hasTables()) {
            return false;
        }

        return DB::table('winner_level_intervals')
            ->where('user_id', $userId)
            ->where('level_interval_id', $interval->legacy_id)
            ->exists();
    }

    private function hasTables(): bool
    {
        return Schema::hasTable('winner_level_intervals') && Schema::hasColumn('winner_level_intervals', 'level_interval_id')
            && Schema::hasTable('level_intervals') && Schema::hasColumn('level_intervals', 'type');
    }
}
