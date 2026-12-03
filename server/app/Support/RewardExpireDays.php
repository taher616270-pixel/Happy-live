<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * A reward's expiry is a DAY COUNT (0 = permanent, N = N days from now), not a date. Passing the raw value to `Carbon::parse`
 * reads a number as a time of day ('1970-01-01 00:00:30', which a `timestamp` column truncates to a zero date) and throws on a numeric
 * string, losing the whole grant. This is the one conversion every reward grant uses.
 */
class RewardExpireDays
{
    /**
     * `end_at` is a `timestamp` column, which MySQL cannot represent past
     * 2038-01-19 - a large day count (or one that overflows int math) would
     * otherwise throw deep inside the DB layer instead of at this seam.
     * Non-absolute diff, floored at 0: diffInDays()'s default $absolute mode
     * always returns a positive count, so once "now" itself passes
     * 2038-01-19 this would keep reporting days of headroom that no longer
     * exist instead of correctly reporting none.
     */
    public static function maxDays(): int
    {
        return max(0, (int) now()->diffInDays(\Carbon\Carbon::parse('2038-01-19'), false));
    }

    /**
     * @param  mixed  $expire  the raw value read off the reward row/request -
     *         expected to be an integer (or numeric string) day count; 0
     *         means "never expires".
     * @param  string  $context  a short dotted key identifying the call site,
     *         for the log line below (e.g. 'feature.reward').
     * @param  array  $logContext  extra fields (user_id, reward id, ...) to
     *         attach to the log line when $expire is not a valid day count.
     * @return string|null  'Y-m-d H:i:s', or null when the reward never
     *         expires (0 days, or an invalid value logged and treated as 0).
     */
    public static function toDateOrNull($expire, string $context, array $logContext = []): ?string
    {
        if (!is_numeric($expire)) {
            Log::error("reward_expire_days.invalid.$context", $logContext + ['expire_raw' => $expire]);

            return null;
        }

        $days = (int) $expire;

        if ($days < 0) {
            Log::error("reward_expire_days.invalid.$context", $logContext + ['expire_raw' => $expire]);
            $days = 0;
        }

        $days = min($days, self::maxDays());

        return $days > 0 ? now()->addDays($days)->format('Y-m-d H:i:s') : null;
    }
}
