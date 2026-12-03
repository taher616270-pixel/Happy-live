<?php

namespace Modules\Wallet\Support\ProfitSources;

use Carbon\CarbonInterface;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The indicators of the "App Earnings" page that belong to a feature: the app's share of the agency target payouts
 * and of the gifts sent. The page sums what the base owns itself (card sales, withdrawals, transfers) and asks this
 * registry for these two, so it names neither feature's table; an indicator nobody registered is 0.
 *
 * A feature registers its sum from its own provider:
 *
 *   AppEarnedIndicators::register(AppEarnedIndicators::GIFT_SHARE_COINS, 'gifts', fn ($from, $to): float => ...);
 *
 * The indicator names are the base's (a typo is refused here, not shown as a silent zero), and one indicator belongs to
 * one feature: a second feature registering it is a LogicException at boot, the same feature registering it again
 * (its provider booting twice) replaces quietly.
 */
final class AppEarnedIndicators
{
    /** The app's share of agency target earnings, in USD. */
    public const TARGET_SHARE_USD = 'target_share_usd';

    /** The app's share of the coins of the gifts sent, in coins. */
    public const GIFT_SHARE_COINS = 'gift_share_coins';

    private const KNOWN = [self::TARGET_SHARE_USD, self::GIFT_SHARE_COINS];

    /** @var array<string, array{owner: string, sum: Closure}> */
    private static array $registered = [];

    /** @param Closure(CarbonInterface, CarbonInterface): float $sum */
    public static function register(string $indicator, string $owner, Closure $sum): void
    {
        if (! in_array($indicator, self::KNOWN, true)) {
            throw new InvalidArgumentException("AppEarnedIndicators: '{$indicator}' is not an indicator of the page");
        }
        if (isset(self::$registered[$indicator]) && self::$registered[$indicator]['owner'] !== $owner) {
            throw new LogicException("AppEarnedIndicators: '{$indicator}' is already registered by '" . self::$registered[$indicator]['owner'] . "' (second registration by '{$owner}')");
        }

        self::$registered[$indicator] = ['owner' => $owner, 'sum' => $sum];
    }

    public static function sum(string $indicator, CarbonInterface $from, CarbonInterface $to): float
    {
        $entry = self::$registered[$indicator] ?? null;

        return $entry === null ? 0.0 : (float) ($entry['sum'])($from, $to);
    }

    public static function forget(string $indicator, string $owner): void
    {
        if ((self::$registered[$indicator]['owner'] ?? null) === $owner) {
            unset(self::$registered[$indicator]);
        }
    }
}
