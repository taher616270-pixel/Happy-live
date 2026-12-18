<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The base's own record of who opened the app and on what: one row per user per day in user_activity_days, written by the app-open check.
 * The first open of a day writes (a cache key per user and day gates the rest, so the hottest endpoint pays one cheap lookup); a later open
 * the same day with another build is ignored on purpose, the day keeps the first.
 */
final class UserActivityDays
{
    public const PLATFORMS = ['android' => 'Android', 'ios' => 'iOS', 'huawei' => 'Huawei'];

    /**
     * A person who is seen today by any other door (a request, a sign-in) is active today even if the app-open check has not run: the
     * day is recorded with the platform and build the server last knew for him, and the open check, when it comes, writes the real ones.
     */
    public static function seen(\App\Models\User $user): void
    {
        $day = \App\Support\Boundaries::today();
        if (! Cache::add("activity.seen.{$user->id}.$day", 1, \App\Support\Boundaries::range()[1])) {
            return;
        }

        [$platform, $version] = (int) $user->ios_version > 0 ? ['ios', $user->ios_version]
            : ((int) $user->huawei_version > 0 ? ['huawei', $user->huawei_version] : ['android', $user->android_version]);
        DB::table('user_activity_days')->insertOrIgnore([
            ['user_id' => $user->id, 'day' => $day, 'platform' => $platform, 'app_version' => max(0, (int) $version), 'created_at' => now()],
        ]);
    }

    /** @param string|null $os the request's OS: Android / IOS / Huawei */
    public static function record(int $userId, ?string $os, int|string|null $version): void
    {
        $day = \App\Support\Boundaries::today();
        if (! Cache::add("activity.$userId.$day", 1, \App\Support\Boundaries::range()[1])) {
            return;
        }

        $platform = $os === 'Huawei' ? 'huawei' : ($os === 'IOS' ? 'ios' : 'android');
        DB::table('user_activity_days')->upsert(
            [['user_id' => $userId, 'day' => $day, 'platform' => $platform, 'app_version' => max(0, (int) $version), 'created_at' => now()]],
            ['user_id', 'day'],
            ['platform', 'app_version'],
        );
    }
}
