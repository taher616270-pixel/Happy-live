<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\VoiceRooms\Entities\LiveTime;

/**
 * The one place a mic session ends. The hours of a host (his achieved day, his target salary) come from the server's clock only: the time
 * between the moment the timer was opened (the engine confirmed the audio track: `track_published` AUDIO) and the moment it is closed here.
 *
 * - an open timer is found whatever day it was opened (an app that died, a session over midnight);
 * - a session over midnight is cut at every midnight of the app timezone: one row per day it touched, each carrying its own hours;
 * - one closer per user at a time: the user's row is locked, the open timers are read again under the lock, and a timer that another closer
 *   already ended writes nothing (two closes of one session never double its hours);
 * - a user has one open timer: if several are open (two racing openers) the oldest is the session, the rest are ended with zero;
 * - a session longer than {@see self::MAX_SESSION_SECONDS} with no close event is not time anyone saw on the mic: it is ended with ZERO hours and
 *   a warning is logged; one shorter than {@see self::MIN_SESSION_SECONDS} counts nothing; hours are kept to five decimals, cut down never up.
 */
final class MicSessions
{
    public const MAX_SESSION_SECONDS = 43200;

    public const MIN_SESSION_SECONDS = 30;

    /**
     * Closes the open timers of the user and answers the hours he has done today; null when he had no open timer.
     */
    public static function closeOpenTimers(int $userId): ?float
    {
        return DB::transaction(function () use ($userId) {
            // the one closer / opener of this user at a time (a gap lock on "no open timer" would deadlock two openers; the row does not)
            DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');

            $timers = LiveTime::query()->where('uid', $userId)->whereNull('end_time')->orderBy('id')->lockForUpdate()->get();
            if ($timers->isEmpty()) {
                return null;
            }

            $now = Carbon::now(config('app.timezone'));
            $seconds = 0;
            foreach ($timers->values() as $i => $timer) {
                $seconds += $i === 0 ? self::close($timer, $now) : self::endEmpty($timer);
            }

            $todayHours = (float) LiveTime::query()->where('uid', $userId)->where('created_at', '>=', $now->copy()->startOfDay())->sum('hours');

            // the engine's audio usage of the month is the agencies' bookkeeping: asked of them, nobody answering means nothing is kept
            if ($seconds > 0) {
                \App\Support\FeatureCalls::call('agency.record_audio_usage', null, $seconds);
            }

            return $todayHours;
        });
    }

    /**
     * Ends with zero hours the open timers of ONE user that are older than the cap: a new session must not find a forgotten timer and be counted as
     * its continuation. Call it inside the transaction that holds the user's row lock, before looking for an open timer.
     */
    public static function endStaleTimersOf(int $userId, ?Carbon $now = null): int
    {
        $now ??= Carbon::now(config('app.timezone'));
        $stale = LiveTime::query()->where('uid', $userId)->whereNull('end_time')->where('start_time', '<', $now->timestamp - self::MAX_SESSION_SECONDS)
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($stale as $timer) {
            Log::warning('mic timer open past the cap when a new session began: ended with zero hours', ['live_time_id' => $timer->id, 'uid' => $userId]);
            self::endWithZero($timer);
        }

        return $stale->count();
    }

    /** Ends every open timer older than the cap with zero hours (the deploy script); answers how many. */
    public static function endStaleTimers(?Carbon $now = null): int
    {
        $now ??= Carbon::now(config('app.timezone'));
        $ended = 0;
        LiveTime::query()->whereNull('end_time')->where('start_time', '<', $now->timestamp - self::MAX_SESSION_SECONDS)->orderBy('id')
            ->chunkById(500, function ($timers) use (&$ended) {
                foreach ($timers as $timer) {
                    DB::transaction(function () use ($timer, &$ended) {
                        $fresh = LiveTime::query()->lockForUpdate()->find($timer->id);
                        if ($fresh !== null && $fresh->end_time === null) {
                            self::endWithZero($fresh);
                            $ended++;
                        }
                    });
                }
            });

        return $ended;
    }

    /** @return int the seconds this timer was credited */
    private static function close(LiveTime $stale, Carbon $now): int
    {
        // the model in hand may be older than the row: read it again under the lock, and write nothing if somebody already ended it
        $timer = LiveTime::query()->lockForUpdate()->find($stale->id);
        if ($timer === null || $timer->end_time !== null) {
            return 0;
        }

        $tz = config('app.timezone');
        $startTs = (int) $timer->start_time;
        $elapsed = max($now->timestamp - $startTs, 0);

        if ($elapsed > self::MAX_SESSION_SECONDS) {
            Log::warning('mic timer open past the cap with no close event: ended with zero hours', ['live_time_id' => $timer->id, 'uid' => $timer->uid, 'open_seconds' => $elapsed]);
            self::endWithZero($timer);

            return 0;
        }
        if ($elapsed < self::MIN_SESSION_SECONDS) {
            self::endWithZero($timer);

            return 0;
        }

        $endTs = $startTs + $elapsed;
        $cursor = Carbon::createFromTimestamp($startTs, $tz);

        $first = true;
        do {
            $midnight = $cursor->copy()->addDay()->startOfDay();
            $segmentEnd = min($midnight->timestamp, $endTs);
            $segmentStart = $cursor->timestamp;
            $hours = self::hoursOf($segmentEnd - $segmentStart);

            if ($first) {
                $timer->end_time = $segmentEnd;
                $timer->hours = $hours;
                $timer->save();
                $first = false;
            } else {
                $row = LiveTime::query()->create([
                    'uid' => $timer->uid, 'start_time' => $segmentStart, 'end_time' => $segmentEnd, 'hours' => $hours,
                    'created_at' => $cursor->copy(), 'updated_at' => $cursor->copy(),
                ]);
                // a row made already closed raises nothing by itself (see LiveTime); this one is the rest of a session the server saw
                $row->raiseMicSession();
            }
            $cursor = $midnight;
        } while ($cursor->timestamp < $endTs);

        return $elapsed;
    }

    private static function endEmpty(LiveTime $stale): int
    {
        $timer = LiveTime::query()->lockForUpdate()->find($stale->id);
        if ($timer !== null && $timer->end_time === null) {
            self::endWithZero($timer);
        }

        return 0;
    }

    private static function endWithZero(LiveTime $timer): void
    {
        $timer->end_time = (int) $timer->start_time;
        $timer->hours = 0;
        $timer->save();
    }

    /** hours to five decimals, cut down (integer arithmetic: no float drift) */
    public static function hoursOf(int $seconds): float
    {
        return intdiv(max($seconds, 0) * 100000, 3600) / 100000;
    }
}
