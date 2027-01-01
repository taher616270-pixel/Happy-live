<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use Modules\Vip\Entities\UserVip;

/**
 * The one word the app reads for where a users_vips row stands (the bag, the running one, the stopped one, the ended one), so no screen
 * decodes is_used / using / expire by itself.
 *
 *   bag     in the bag, never started: is_used 0, using 0, no end (the time starts at the first use)
 *   active  running now: is_used 1 (and not ended)
 *   paused  started once, switched off by the user: is_used 0, using 1, the end stays
 *   ended   its end has passed
 */
final class VipState
{
    public const BAG = 'bag';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const ENDED = 'ended';

    public static function of(UserVip $row, ?int $now = null): string
    {
        $now ??= time();
        $expire = $row->expire === null ? null : (int) $row->expire;
        // 0 is a permanent one, NULL one that never started
        if ($expire !== null && $expire > 0 && $expire < $now) {
            return self::ENDED;
        }
        // running = switched on AND an end that is still ahead (or none, 0): the same rule PrivilegeGate::loadLevels reads, so a row the gate
        // gives nothing to is never called active. A switched-on row with no end holds nothing and is not shown as running.
        if ((int) $row->is_used === 1 && $expire !== null) {
            return self::ACTIVE;
        }

        return $expire === null && (int) $row->using === 0 ? self::BAG : self::PAUSED;
    }

    /** the end as a timestamp the app counts down to; null when it never started, 0 never ends */
    public static function endsAt(UserVip $row): ?int
    {
        return $row->expire === null ? null : (int) $row->expire;
    }

    /** the whole length the row grants, in days (days of a unit x units) */
    public static function totalDays(UserVip $row): int
    {
        return max(0, (int) $row->days) * max(1, (int) $row->qty);
    }
}
