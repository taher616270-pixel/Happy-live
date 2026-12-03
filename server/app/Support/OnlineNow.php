<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Online now": the people connected at this moment, from the server's own record and never from the realtime channel alone.
 *
 * A person is online while users.online is 1 AND his last request is no older than windowMinutes(). Every signed-in request (and every
 * sign-in) renews it, a sign-out or an app close clears it at once, and a phone that just dies drops out when the window passes.
 * Everything that counts, lists or shows "online" asks here, so the dashboard, the user list and the app agree.
 */
final class OnlineNow
{
    /** how long after the last sign of life a person still counts as connected, unless the panel setting says otherwise */
    public const WINDOW_MINUTES = 2;

    /** panel key: the window in whole minutes (1 to 60); absent, blank or unusable means WINDOW_MINUTES */
    public const WINDOW_SETTING = 'online_window_minutes';

    /** at most one write per person per this many seconds (the renewal is on the hottest path) */
    private const RENEW_EVERY_SECONDS = 30;

    /** the connected people among the rows of this query (an Eloquent / query builder, or a grid's model; $table qualifies the columns) */
    public static function apply($query, string $table = '')
    {
        $prefix = $table === '' ? '' : $table . '.';

        return $query->where($prefix . 'online', 1)->where($prefix . 'last_seen_at', '>=', self::since());
    }

    /** the same rule as apply(), for one person already loaded: users.online and users.last_seen_at */
    public static function is(mixed $online, $lastSeenAt): bool
    {
        if (! $online || ! $lastSeenAt) {
            return false;
        }

        return \Illuminate\Support\Carbon::parse($lastSeenAt)->greaterThanOrEqualTo(self::since());
    }

    /** the window in minutes: the panel setting when it is a whole number from 1 to 60, else the default (a blank must never mean 0 = nobody online) */
    public static function windowMinutes(): int
    {
        $raw = trim((string) \App\Helpers\Common::getSettingValue(self::WINDOW_SETTING));

        return ctype_digit($raw) && (int) $raw >= 1 && (int) $raw <= 60 ? (int) $raw : self::WINDOW_MINUTES;
    }

    /** how often the app should ping: half the window, so one lost ping never drops a person */
    public static function pingEverySeconds(): int
    {
        return max(15, intdiv(self::windowMinutes() * 60, 2));
    }

    /** the oldest last request that still counts */
    public static function since(): \Illuminate\Support\Carbon
    {
        return now()->subMinutes(self::windowMinutes());
    }

    /** this person was just seen (a request, a sign-in): connected, and active today */
    public static function renew(int $userId, bool $force = false): void
    {
        if (! $force && ! Cache::add("online.renew.$userId", 1, self::RENEW_EVERY_SECONDS)) {
            return;
        }

        $now = now();
        DB::table('users')->where('id', $userId)->update(['online' => 1, 'last_seen_at' => $now]);
    }

    /** this person signed out or closed the app: not connected any more, at once */
    public static function clear(int $userId): void
    {
        Cache::forget("online.renew.$userId");
        DB::table('users')->where('id', $userId)->update(['online' => 0]);
    }
}
