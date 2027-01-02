<?php

declare(strict_types=1);

namespace Modules\Targets\Support;

/**
 * The target pricing: the admin types the diamonds of a level or a unit, the system values them in
 * dollars at THE one coin price (a gift's coin is a host's diamond, 1:1, so the diamonds of $1 are the coins of $1 - CoinRate), and the
 * admin splits that value in four percentages - the host, the agency, the BD and the app - that sum to 100.
 *
 * The dollars are worked out HERE, once, when the level or the unit is saved, at the price of that moment (kept with it: a later price
 * applies to what is saved later only). They are written into the amount columns the engine already pays from (TierAmounts,
 * UnitTargetLedger::perUnitAmounts): one way money is paid, and no price is read when it is.
 *
 * Rounding never pays more than the value: the host in whole cents (the host is paid in cents), the agency and the BD at four decimals,
 * each cut down, and whatever the cuts leave is the app's - recorded as profit, paid to nobody.
 */
final class TargetSplit
{
    /** decimal(5,2): a percentage has two decimals at most */
    public const PERCENT_SCALE = 2;

    /** the engine's amount scale (TierAmounts::SCALE, UnitTargetPolicy::AMOUNT_SCALE) */
    public const AMOUNT_SCALE = 4;

    /** the host is paid in cents */
    public const HOST_SCALE = 2;

    /** a percentage as typed: 0 to 100, two decimals at most */
    public static function isPercent(string $value): bool
    {
        return preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) === 1 && bccomp($value, '100', self::PERCENT_SCALE) <= 0;
    }

    /** the four percentages sum to exactly 100 */
    public static function sumsTo100(string $host, string $agency, string $bd, string $app): bool
    {
        $sum = bcadd(bcadd($host, $agency, self::PERCENT_SCALE), bcadd($bd, $app, self::PERCENT_SCALE), self::PERCENT_SCALE);

        return bccomp($sum, '100', self::PERCENT_SCALE) === 0;
    }

    /** the dollars of $diamonds at $coinRate coins per $1, cut to four decimals */
    public static function value(int|string $diamonds, int $coinRate): string
    {
        return bcdiv((string) $diamonds, (string) $coinRate, self::AMOUNT_SCALE);
    }

    /**
     * @param array{host: string, agency: string, bd: string} $percents
     * @return array{value: string, host: string, agency: string, bd: string, app: string} dollars at four decimals
     */
    public static function of(int|string $diamonds, int $coinRate, array $percents): array
    {
        $share = fn (string $percent, int $scale) => bcadd(
            bcdiv(bcmul((string) $diamonds, $percent, self::PERCENT_SCALE), bcmul((string) $coinRate, '100'), $scale),
            '0',
            self::AMOUNT_SCALE
        );
        $value = self::value($diamonds, $coinRate);
        $host = $share($percents['host'], self::HOST_SCALE);
        $agency = $share($percents['agency'], self::AMOUNT_SCALE);
        $bd = $share($percents['bd'], self::AMOUNT_SCALE);

        return [
            'value' => $value,
            'host' => $host,
            'agency' => $agency,
            'bd' => $bd,
            'app' => bcsub($value, bcadd(bcadd($host, $agency, self::AMOUNT_SCALE), $bd, self::AMOUNT_SCALE), self::AMOUNT_SCALE),
        ];
    }

    /** the coin price now, or null when none is set (nothing is priced then: the pages say so and refuse to save) */
    public static function coinRate(): ?int
    {
        try {
            $rate = app(\App\Contracts\CoinRate::class)->current();
        } catch (\App\Exceptions\CoinRateUnavailable) {
            return null;
        }

        return $rate > 0 ? $rate : null;
    }
}
