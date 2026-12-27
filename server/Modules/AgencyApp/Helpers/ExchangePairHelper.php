<?php

namespace Modules\AgencyApp\Helpers;

/**
 * Pure math for the admin exchange pair "X diamonds -> Y coins".
 *
 * The pair is storable when a whole percentage P gives exactly Y coins for X diamonds: 100 * Y = P * X. It is judged in whole numbers only
 * (Salim 11-17, big numbers): X and Y reach 9e15 (a client sets $1 = 50,000,000 coins), where the old float expression
 * (P / 100) * X stops being exact. 100 * 9e15 = 9e17 still fits a 64-bit int. A figure that arrives as a float or as decimal text is taken only
 * when it is a whole number (wholeNumber()).
 */
class ExchangePairHelper
{
    public const MAX_PAIR_VALUE = 9_000_000_000_000_000;

    /**
     * The equivalent whole exchange_coin_percentage for the pair, or null when no whole percentage gives exactly Y for X.
     */
    public static function equivalentPercentage(int $x, int $y): ?int
    {
        if ($x < 1 || $y < 1 || $x > self::MAX_PAIR_VALUE || $y > self::MAX_PAIR_VALUE) {
            return null;
        }
        if ((100 * $y) % $x !== 0) {
            return null;
        }

        return intdiv(100 * $y, $x);
    }

    /**
     * A figure the form or an old client sent (an int, a whole float, "100000000000", "100000000000.00") as a whole number from 1 to
     * MAX_PAIR_VALUE; null for a fraction, a sign, an exponent, text, or anything past the limit. A float is taken only below 2^53, where it
     * is still exact.
     */
    public static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 && $value <= self::MAX_PAIR_VALUE ? $value : null;
        }
        if (is_float($value)) {
            if (! is_finite($value) || floor($value) !== $value || $value < 1 || $value >= 9007199254740992.0) {
                return null;
            }

            return self::wholeNumber((int) $value);
        }
        if (! is_string($value) || preg_match('/\A\s*0*([1-9][0-9]{0,15})(?:\.0*)?\s*\z/', $value, $m) !== 1) {
            return null;
        }

        return self::wholeNumber((int) $m[1]);
    }

    /**
     * Nearest valid coin values (below, above) around a rejected Y for X
     * diamonds. Either bound may be null when nothing valid exists nearby.
     *
     * @return array{0: ?int, 1: ?int}
     */
    public static function nearestValidCoins(int $x, int $y): array
    {
        if ($x < 1 || $x > self::MAX_PAIR_VALUE) {
            return [null, null];
        }

        // (100 * c) % x === 0  =>  c must be a multiple of x / gcd(100, x).
        $step = intdiv($x, self::gcd(100, $x));

        $low = null;
        $candidate = intdiv($y, $step) * $step;
        for ($i = 0; $i < 1000 && $candidate >= $step; $i++, $candidate -= $step) {
            if ($candidate < $y && self::equivalentPercentage($x, $candidate) !== null) {
                $low = $candidate;
                break;
            }
        }

        $high = null;
        $candidate = intdiv($y, $step) * $step + $step;
        for ($i = 0; $i < 1000 && $candidate <= self::MAX_PAIR_VALUE; $i++, $candidate += $step) {
            if ($candidate > $y && self::equivalentPercentage($x, $candidate) !== null) {
                $high = $candidate;
                break;
            }
        }

        return [$low, $high];
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }
}
