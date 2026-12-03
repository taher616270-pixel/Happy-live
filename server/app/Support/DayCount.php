<?php

namespace App\Support;

use App\Exceptions\InvalidDurationException;

/**
 * The arithmetic of a duration in days and of the end timestamp that stores it - how many days may be typed,
 * whether a day count is valid, what an admin screen does with the days typed. It names no feature: whoever stores a duration
 * applies it to its own items (this class only counts days).
 */
final class DayCount
{
    /**
     * A duration is FREE - the admin types what he wants - but it must be there and it must be at least one
     * day. There is no product ceiling any more; the only limit left is a technical one, the largest timestamp the column that
     * stores the end can hold: every `expire` column that holds an end is an unsigned INT (to 2106-02-07).
     */
    public const EXPIRE_MAX = 4294967295;

    /**
     * The most days one duration may be typed or granted: the days between 2026-10-09 and the last second the column holds, minus a
     * day of slack. FIXED on purpose - a limit that shrinks every day would turn a product that was valid yesterday into one that
     * cannot be saved or sold today. What an item actually ENDS at is still clamped to horizon() when it starts.
     */
    public const MAX_DAYS = 28974;
    /**
     * The units a duration may be typed in. The database holds DAYS, so every unit is
     * turned into whole days here - one table for the panel, the API and the scripts. A month is 30 days and a year 365, always.
     * Hours are accepted only when they make whole days (24, 48 ...): nothing in the schema is finer than a day.
     */
    public const UNIT_DAYS = [
        'hours'  => 1 / 24,
        'days'   => 1,
        'months' => 30,
        'years'  => 365,
    ];

    public static function maxDays(): int
    {
        return self::MAX_DAYS;
    }

    /** A whole, positive day count that still fits the column. "7" counts, "7.5", "abc", null, 0, -3 do not. */
    public static function isValidDays($days, ?int $max = null): bool
    {
        $max ??= self::maxDays();

        if (is_int($days)) {
            return $days >= 1 && $days <= $max;
        }

        if (is_string($days) && preg_match('/^\d{1,6}$/', $days) === 1) {
            return (int) $days >= 1 && (int) $days <= $max;
        }

        return false;
    }

    /** The furthest an item's `expire` can be stored (the column's own limit; nothing below it is refused). */
    public static function horizon(): int
    {
        return self::EXPIRE_MAX;
    }

    public static function isBlank($typed): bool
    {
        return $typed === null || (is_string($typed) && trim($typed) === '');
    }

    /**
     * What an admin grant screen does with the days the operator typed:
     * blank -> the product's own duration; anything typed must be a whole
     * number of at least 1 (and one that can be stored) - never 0, never open-ended, never silently
     * replaced by something else.
     *
     * @throws InvalidDurationException
     */
    public static function adminDays($typed, ?int $fallback): int
    {
        if ($typed === null || (is_string($typed) && trim($typed) === '')) {
            if ($fallback === null) {
                throw new InvalidDurationException('No days typed and the product has no duration.');
            }

            return $fallback;
        }

        if (! self::isValidDays(is_string($typed) ? trim($typed) : $typed)) {
            throw new InvalidDurationException('Days must be a whole number of at least 1.');
        }

        return (int) $typed;
    }


    /**
     * The rules of EVERY panel field that takes a duration in days: required (blank is refused, not "for ever"),
     * a whole number, 1 to $max. One list, so no form can be looser than another.
     *
     * @return array<int, string>
     */
    public static function formRules(?int $max = null): array
    {
        $max ??= self::maxDays();
        return ['required', 'integer', 'min:1', 'max:' . $max];
    }
}
