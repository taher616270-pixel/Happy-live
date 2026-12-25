<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services\LevelRewards;

use Illuminate\Support\Facades\Cache;
use Modules\VoiceRooms\Entities\RoomLevelRewardInterval;
use Modules\VoiceRooms\Entities\RoomLevelRewardWinner;

/**
 * The rewards of one room level interval are given to one owner ONCE (the levels' LevelRewardOnce, brought with the rewards): the
 * check and the giving happen under one lock per (owner, interval), and the check is the winner row the giving writes, so whoever comes
 * second (a double dispatch, a retry after the job died at its end) finds it and gives nothing. An interval the levels already paid this
 * owner for (before the rewards came to the rooms) is taken too.
 *
 * The lock is a cache lock (redis in production), never held on the user's row. A worker that cannot get it in a minute fails and the queue
 * retries it, which then finds the winner rows. If a worker dies half way, the rows it wrote stay and the retry gives nothing more: a reward
 * missed is the lesser harm than coins given twice.
 */
final class RoomLevelRewardOnce
{
    private const LOCK_SECONDS = 600;

    /** how long a worker waits for the lock of the same (owner, interval) before it fails and is retried; a test shortens it */
    public static int $waitSeconds = 60;

    /**
     * @param  \Closure(): void  $deliver  gives the interval's rewards and writes their winner rows
     * @return bool false when the interval was already taken by this owner (nothing was given)
     *
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException when another worker holds the lock for too long
     */
    public static function run(int $userId, RoomLevelRewardInterval $interval, \Closure $deliver): bool
    {
        $lock = Cache::lock("voice_rooms.level-reward:{$userId}:{$interval->id}", self::LOCK_SECONDS);
        $lock->block(self::$waitSeconds);

        try {
            if (self::taken($userId, $interval)) {
                return false;
            }
            $deliver();

            return true;
        } finally {
            $lock->release();
        }
    }

    /** taken by the interval itself, whatever its bounds are now: bounds the panel changed after the owner won it do not make it new */
    public static function taken(int $userId, RoomLevelRewardInterval $interval): bool
    {
        return RoomLevelRewardWinner::query()
            ->where('user_id', $userId)
            ->where('interval_id', $interval->id)
            ->exists()
            || app(LegacyLevelsRoomRewards::class)->taken($userId, $interval);
    }
}
