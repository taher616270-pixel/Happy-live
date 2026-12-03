<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Levels\Entities\LevelInterval;
use Modules\Levels\Entities\WinnerLevelInterval;

/**
 * The rewards of one level interval are given to one user ONCE (#1278). Two workers handling the same level-up (a double dispatch, a
 * retry after the job died at its end) used to both see "not taken yet" and both give everything - coins included. Now the check and the
 * giving happen under one lock per (user, interval), and the check is the winner row the giving writes: whoever comes second finds it and gives nothing.
 *
 * The lock is a cache lock (redis in production): it is never held on the user's row, because the vip / ware rewards take their time and
 * the user spends meanwhile. A worker that cannot get it in a minute fails and the queue retries it, which then finds the winner rows.
 * If a worker dies half way, the rows it had written stay and the retry gives nothing more: a reward missed is the lesser harm than coins given twice.
 */
final class LevelRewardOnce
{
    private const LOCK_SECONDS = 600;

    /** how long a worker waits for the lock of the same (user, interval) before it fails and is retried; a test shortens it */
    public static int $waitSeconds = 60;

    /**
     * @param  \Closure(): void  $deliver  gives the interval's rewards and writes their winner rows
     * @return bool false when the interval was already taken by this user (nothing was given)
     *
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException when another worker holds the lock for too long
     */
    public static function run(int $userId, LevelInterval $interval, \Closure $deliver): bool
    {
        $lock = Cache::lock("level-reward:{$userId}:{$interval->id}", self::LOCK_SECONDS);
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

    public static function taken(int $userId, LevelInterval $interval): bool
    {
        return WinnerLevelInterval::query()
            ->where('user_id', $userId)
            ->where('min', $interval->min)
            ->where('max', $interval->max)
            ->where('level_interval_id', $interval->id)
            ->exists();
    }
}
