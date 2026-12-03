<?php

namespace Modules\Wallet\Support;

/**
 * The coins an admin charge in USD is worth: `amount x rate`, whole coins, truncated toward zero.
 *
 * `(int) ($amount * $rate)` is a float product: 0.57 x 100 = 56.99999999999999, so the user got 56 coins
 * for $0.57 and the charge row and the log recorded the short number. The product is taken in decimal
 * with bcmath instead. Truncation is deliberate and is what the old `(int)` cast did, so results are the same
 * wherever the float was exact; the amount is cut (never rounded) to its 2 decimals and the rate to 6, so
 * 0.575 x 100 is 57 and 1.005 x 100 is 100, not 58 and 101.
 */
final class ChargeCoins
{
    public static function for(string|int|float $amount, string|int|float $rate): int
    {
        return (int) bcmul(self::decimal($amount, 2), self::decimal($rate, 6), 0);
    }

    /**
     * A plain decimal string cut to $scale places. A string already in plain form is cut as it is; anything
     * else (a float, "1e2", " 7") goes through a fixed 10-place rendering first, which carries no exponent
     * and no binary noise at the places that matter, and is then cut the same way.
     */
    private static function decimal(string|int|float $value, int $scale): string
    {
        if (! is_string($value) || ! preg_match('/^-?\d+(\.\d+)?\z/', $value)) {
            $value = sprintf('%.10F', (float) $value);
        }

        return bcadd($value, '0', $scale);
    }
}
