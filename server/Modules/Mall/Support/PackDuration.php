<?php

namespace Modules\Mall\Support;

use App\Exceptions\InvalidDurationException;
use App\Support\DayCount;
use Illuminate\Support\Facades\Log;

/**
 * voice-room/meow-live-backend#420: whether a store product / a pack may be granted, and for how long. The days arithmetic is
 * App\Support\DayCount; this is the part that reads a product (ware) or a pack.
 *
 * The arguments typed `object` are duck-typed on purpose: $ware carries `id`, `type`, `get_type` and `expire`, $pack carries `days`,
 * `expire` and save().
 */
final class PackDuration
{
    /** The days `$qty` units of this product are worth. */
    public static function wareDaysFor(object $ware, int $qty): int
    {
        return self::resolve($ware) * $qty;
    }

    /**
     * May this many units be sold at once? Granted in full or not sold at all: the activation clamps to the ceiling
     * (for old data), so a purchase whose total passes it would take the coins and hand back less.
     */
    public static function wareQuantityFits(object $ware, int $qty): bool
    {
        $unit = self::wareDays($ware);

        return $unit !== null && $qty >= 1 && self::purchaseFits($unit, $qty);
    }

    /** The product's own duration in days, or null when it has none. */
    public static function wareDays(object $ware): ?int
    {
        return DayCount::isValidDays($ware->expire) ? (int) $ware->expire : null;
    }

    /** May this product be sold / granted at all? */
    public static function wareIsGrantable(object $ware): bool
    {
        return self::wareDays($ware) !== null;
    }

    /**
     * The number of days to stamp on a new pack.
     *
     * @param  mixed  $rewardDays  a reward row's own day count, or null when
     *                             the caller has none. Honoured only if valid.
     *
     * @throws InvalidDurationException when neither the reward nor the
     *         product carries a positive duration (and the type is not exempt).
     */
    public static function resolve(object $ware, $rewardDays = null): int
    {
        $days = self::resolveOrNull($ware, $rewardDays);

        if ($days === null) {
            throw new InvalidDurationException(
                __('Ware :id has no positive duration; refusing to grant it.', ['id' => $ware->id])
            );
        }

        return $days;
    }

    /**
     * Same decision as resolve(), for the bulk reward distributors: a prize
     * whose product has no duration is skipped (null, and logged), it never
     * throws - one bad product must not stop the coins, the other prizes, or
     * the marker that says a batch was handed out (#420, adversarial review).
     */
    public static function resolveOrNull(object $ware, $rewardDays = null): ?int
    {
        if (DayCount::isValidDays($rewardDays)) {
            return (int) $rewardDays;
        }

        $own = self::wareDays($ware);

        if ($own === null) {
            Log::error('pack_duration.refused', [
                'ware_id'     => $ware->id,
                'ware_type'   => $ware->type,
                'ware_expire' => $ware->expire,
                'reward_days' => $rewardDays,
            ]);

            return null;
        }

        if ($rewardDays !== null && $rewardDays !== '' && (int) $rewardDays !== 0) {
            Log::warning('pack_duration.reward_days_invalid_used_ware_duration', [
                'ware_id' => $ware->id, 'reward_days' => $rewardDays, 'used' => $own,
            ]);
        }

        return $own;
    }

    /**
     * Backstop for Pack::creating. A new pack holds its item for a finite
     * time: either `days` is a positive count (the clock starts on first
     * use), or `expire` is already a future timestamp. `expire = 0` is the
     * permanent marker and is never accepted on a new pack.
     *
     * @throws InvalidDurationException
     */
    public static function assertNewPackIsFinite(array $attributes): void
    {
        $expire = $attributes['expire'] ?? null;

        if ($expire !== null && (! is_numeric($expire) || (int) $expire <= 0)) {
            throw new InvalidDurationException(__('A new pack cannot be created with expire = :expire.', ['expire' => json_encode($expire)]));
        }

        if ($expire !== null && (int) $expire > time()) {
            if ((int) $expire > DayCount::horizon()) {
                throw new InvalidDurationException(__('A new pack cannot end after the latest date its column can hold.'));
            }

            return;
        }

        if (DayCount::isValidDays($attributes['days'] ?? null)) {
            return;
        }

        throw new InvalidDurationException(
            __('A new pack needs a positive number of days or a future expire; got days=:days, expire=:expire.', ['days' => json_encode($attributes['days'] ?? null), 'expire' => json_encode($expire)])
        );
    }

    /**
     * The admin "add days / remove days" edit on a pack that already exists.
     * A pack that has not started yet (expire NULL) moves its `days`; one that
     * is running moves its `expire`. Either way the result has to stay a
     * positive amount of time: taking away more than is left would land on 0 -
     * which reads as "permanent" - or below it, and is refused instead.
     *
     * @throws InvalidDurationException
     */
    public static function adjust(object $pack, int $days, bool $raise): void
    {
        if ($days < 1) {
            throw new InvalidDurationException(__('Adjust by at least one day.'));
        }

        $delta = $raise ? $days : -$days;

        if ($pack->expire === null) {
            $new = (int) $pack->days + $delta;

            if ($new < 1) {
                throw new InvalidDurationException(__('That would leave the pack with no duration.'));
            }

            if ($new > DayCount::maxDays()) {
                throw new InvalidDurationException(__('That is more days than can be stored.'));
            }

            $pack->days = $new;
        } elseif ((int) $pack->expire > 0) {
            $new = (int) $pack->expire + ($delta * 86400);

            if ($new <= time()) {
                throw new InvalidDurationException(__('That would end the pack in the past.'));
            }

            if ($new > DayCount::horizon()) {
                throw new InvalidDurationException(__('That ends after the latest date that can be stored.'));
            }

            $pack->expire = $new;
        } else {
            throw new InvalidDurationException(__('This pack is already permanent; it has no duration to adjust.'));
        }

        $pack->save();
    }

    /**
     * Backstop for Ware saving: a product put on sale or granted must carry a
     * duration. Only the shapes that mint "forever" are refused; the VIP-owned
     * wares (get_type 1) take their duration from the member's VIP, not from
     * the product, and are out of this rule.
     *
     * @throws InvalidDurationException
     */
    public static function assertWareHasDuration(object $ware): void
    {
        if ((int) $ware->get_type === 1) {
            return;
        }

        if (self::wareDays($ware) === null) {
            throw new InvalidDurationException(
                __('A store product needs a duration of at least 1 day; got expire=:expire.', ['expire' => json_encode($ware->expire)])
            );
        }
    }

    /**
     * The most days a PURCHASE may grant today. The typed limit above is fixed, but a pack ends at the column's last second
     * (horizon()), and the days left until it shrink by one every day: a purchase of MAX_DAYS made today would charge all of it and
     * deliver fewer. The sale gates (the features' purchase-fits checks, the pack-extension checks) use this one so a purchase is
     * granted in full or refused BEFORE any credit moves.
     */
    public static function purchaseMaxDays(): int
    {
        return max(0, min(DayCount::MAX_DAYS, intdiv(DayCount::EXPIRE_MAX - time(), 86400)));
    }

    /**
     * Does `$qty` units of `$unit` days fit what can be delivered today? One exception: a product kept at the longest
     * duration (MAX_DAYS) is the "for life" product; ONE unit of it is sold and delivered to the column's last second. Two units, or a
     * shorter product that still passes the horizon, are refused before any credit moves.
     */
    public static function purchaseFits(int $unit, int $qty): bool
    {
        if ($qty === 1 && $unit === DayCount::MAX_DAYS) {
            return true;
        }

        return $unit * $qty <= self::purchaseMaxDays();
    }

    /** What a refused purchase says: asking for one unit cannot be fixed by "buy a smaller quantity" */
    public static function purchaseRefusalMessage($qty): string
    {
        return (int) $qty === 1
            ? 'this duration is longer than can be delivered today'
            : 'this duration is over the maximum, buy a smaller quantity';
    }

    /**
     * A purchase is `qty` units and `qty` units last qty x the product's own duration - on every way the units
     * arrive. A quantity is a whole number of at least 1;
     * "2.5", "abc", a list, a boolean, 0 and negatives are not quantities (a fractional one used to be charged by the
     * fraction and granted by the floor).
     */
    public static function wholeQuantity($qty): ?int
    {
        // An int, a whole float (a JSON 3.0) BELOW 2^63, or a canonical digit string that fits an int.
        // '+2', ' 2', '2.0', '1e1', '2abc', a float of 2^63 or more and a digit string past PHP_INT_MAX are not quantities
        // (422). What is a quantity but too many units for one purchase - up to PHP_INT_MAX - is refused afterwards by
        // the quantity-fits check (405).
        if (is_int($qty)) {
            return $qty >= 1 ? $qty : null;
        }

        if (is_float($qty)) {
            // 2^63 itself is not an int: (float) PHP_INT_MAX rounds UP to it, so the bound is strict and written as the
            // float it is
            return is_finite($qty) && floor($qty) == $qty && $qty >= 1 && $qty < 9223372036854775808.0 ? (int) $qty : null;
        }

        if (is_string($qty) && preg_match('/\A[1-9][0-9]*\z/', $qty) && filter_var($qty, FILTER_VALIDATE_INT) !== false) {
            return (int) $qty;
        }

        return null;
    }

    /**
     * Where a pack that is RENEWED ends: the renewal adds to what the pack still has, it never replaces it.
     *
     *  - expire 0 (permanent): stays 0. A renewal does not turn a card that never ends into one that does;
     *  - expire in the future: that end + the days bought (100 left + 30 paid = 130);
     *  - expire in the past: starts again from now (+ the days bought);
     *  - expire NULL (never started - for a card nothing else starts later): started now, with the days it was
     *    already holding (a valid `days`) + the days bought, so nothing it held is lost.
     *
     * null when the result would pass the ceiling (or the card holds legacy days past it): the caller refuses BEFORE any
     * credit moves.
     *
     * @param  mixed  $storedDays  the pack's `days` (only read when it has not started)
     */
    public static function renewedExpire(?int $expire, $storedDays, int $boughtDays, int $now): ?int
    {
        if ($expire === 0) {
            return 0;
        }

        if ($expire === null) {
            // a legacy `days` past the ceiling is NOT "no days": the card holds more than can ever run, so it is
            // refused (null) rather than silently started with only the days bought
            if (is_numeric($storedDays) && (int) $storedDays > DayCount::maxDays()) {
                return null;
            }

            $held = DayCount::isValidDays($storedDays) ? (int) $storedDays : 0;
            $end = $now + ($held + $boughtDays) * 86400;
        } elseif ($expire > $now) {
            $end = $expire + $boughtDays * 86400;
        } else {
            $end = $now + $boughtDays * 86400;
        }

        return $end > DayCount::horizon() ? null : $end;
    }

    /**
     * Is this (expire, days) pair an item that never ends? `expire` 0 or below
     * is the permanent marker; NULL is "not started", and only forever when
     * there are no days to start it with.
     */
    public static function isForever($expire, $days): bool
    {
        if ($expire === null) {
            return ! DayCount::isValidDays($days);
        }

        return (int) $expire <= 0;
    }
}
