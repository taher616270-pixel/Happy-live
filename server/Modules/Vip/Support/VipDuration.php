<?php

namespace Modules\Vip\Support;

use App\Support\DayCount;
use Illuminate\Support\Facades\Log;

/**
 * #420 / #425: whether a VIP level may be sold or granted, and for how long. A VIP is held in `users_vips.expire`, an INT UNSIGNED:
 * one limit for every duration (App\Support\DayCount), and a VIP waiting unactivated in the bag is never cut short by a 2038 wall.
 */
final class VipDuration
{
    /**
     * A paid-for VIP must be granted in full or not sold at all: activation clamps
     * to the ceiling (for the admin and for old data), so a purchase whose
     * days x qty passes it would take the money and hand back less (#420).
     */
    public static function vipPurchaseFits($perUnitDays, $qty): bool
    {
        return DayCount::isValidDays($perUnitDays, DayCount::maxDays()) && \Modules\Vip\Support\VipDuration::purchaseFits((int) $perUnitDays, max(1, (int) $qty));
    }

    /**
     * Why a VIP purchase must be refused before any coin moves, or null when it
     * may go ahead: a level with no duration is never sold (#425/#424), and a
     * quantity that would pass the ceiling would be granted less than paid for.
     */
    public static function vipPurchaseRefusal(object $vip, $qty): ?string
    {
        if (! DayCount::isValidDays($vip->expire, DayCount::maxDays())) {
            return 'this vip has no duration, it cannot be bought';
        }

        return self::vipPurchaseFits($vip->expire, $qty)
            ? null
            : \Modules\Vip\Support\VipDuration::purchaseRefusalMessage($qty);
    }

    /** the longest duration, in days, a purchase made today can be delivered in full (the column ends at DayCount::EXPIRE_MAX) */
    public static function purchaseMaxDays(): int
    {
        return max(0, min(DayCount::MAX_DAYS, intdiv(DayCount::EXPIRE_MAX - time(), 86400)));
    }

    /** `$qty` units of `$unit` days fit what can be delivered today; one unit of the longest duration is the "for life" level and is sold */
    public static function purchaseFits(int $unit, int $qty): bool
    {
        if ($qty === 1 && $unit === DayCount::MAX_DAYS) {
            return true;
        }

        return $unit * $qty <= self::purchaseMaxDays();
    }

    public static function purchaseRefusalMessage($qty): string
    {
        return (int) $qty === 1
            ? 'this duration is longer than can be delivered today'
            : 'this duration is over the maximum, buy a smaller quantity';
    }

    /** A VIP level's own duration (per unit), or null when it has none. */
    public static function vipDays(object $vip): ?int
    {
        return DayCount::isValidDays($vip->expire, DayCount::maxDays()) ? (int) $vip->expire : null;
    }

    /**
     * Days for a VIP grant from a reward row: the reward's own count when it is
     * a real one, else the VIP level's duration, else null (skipped, logged).
     * A VIP with no duration is never granted - not bought, not gifted, not
     * given by an admin or an event (#425 / #424).
     */
    public static function vipDaysOrNull(object $vip, $rewardDays = null): ?int
    {
        if (DayCount::isValidDays($rewardDays)) {
            return (int) $rewardDays;
        }

        $own = self::vipDays($vip);

        if ($own === null) {
            Log::error('pack_duration.vip_refused', ['vip_id' => $vip->id, 'vip_expire' => $vip->expire, 'reward_days' => $rewardDays]);
        }

        return $own;
    }
}
