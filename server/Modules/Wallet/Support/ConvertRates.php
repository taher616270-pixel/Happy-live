<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Contracts\CoinRate as CoinRatePort;
use App\Helpers\Common;
use App\Services\SettingsService;

/**
 * The conversion rates of the wallet, all of them a PERCENT of the one coin price N (coins per 1 USD, App\Contracts\CoinRate), never a price of their own:
 *
 *   dollar -> coins, to myself / to another user / to a shipping agency:  coins = usd x N x percent
 *   user diamond -> coins:                                                 coins = diamonds x percent   (a diamond is worth 1/N dollars)
 *
 * A percent is stored in basis points (1..10000 = 0.01%..100.00%) in the settings (`convert_pct_*`). It can never exceed 100%: nothing in
 * the app gives more coins than the price N says (a fee, never a bonus). A destination with no percent set cannot convert (null), it is never
 * priced at a default. Every conversion reports the N and the percent it used, so the row it creates can keep both.
 */
final class ConvertRates
{
    public const SELF = 'self';
    public const USER = 'user';
    public const AGENT = 'agent';
    public const DIAMOND = 'diamond';

    public const MAX_BP = 10000;

    private const KEYS = [
        self::SELF => 'convert_pct_dollar_self',
        self::USER => 'convert_pct_dollar_user',
        self::AGENT => 'convert_pct_dollar_agent',
        self::DIAMOND => 'convert_pct_diamond',
    ];

    /**
     * The switch beside each dollar conversion: a host may move his dollars to himself, to another user or to a charging agent. The settings keep the names they always
     * had (the charge doors and the BD wallet read them: a switch nobody wrote is on) and they are saved with the prices, since a closed door and a price go together.
     */
    public const SWITCHES = [
        self::SELF => 'charge_user_to_self',
        self::USER => 'charge_user_to_user',
        self::AGENT => 'charge_user_to_agent',
    ];

    /** @return list<string> */
    public static function destinations(): array
    {
        return array_keys(self::KEYS);
    }

    public static function key(string $destination): string
    {
        return self::KEYS[$destination] ?? throw new \InvalidArgumentException("unknown conversion destination '{$destination}'");
    }

    public static function isValidBp(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,5}\z/', $value) === 1)) && (int) $value >= 1 && (int) $value <= self::MAX_BP;
    }

    /** @return int|null basis points (1..10000) or null when the destination has none set (or a stored value outside the range: refused, not clamped) */
    public static function bp(string $destination): ?int
    {
        $value = Common::getSettingValue(self::key($destination));

        return self::isValidBp(is_string($value) ? trim($value) : $value) ? (int) $value : null;
    }

    /** the percent as a display number (e.g. 90.0 for 9000) */
    public static function percent(string $destination): ?float
    {
        $bp = self::bp($destination);

        return $bp === null ? null : $bp / 100;
    }

    /** @throws \InvalidArgumentException a percent outside 0.01..100 */
    public static function set(string $destination, int $bp): void
    {
        if (! self::isValidBp($bp)) {
            throw new \InvalidArgumentException('a conversion percent is from 0.01% to 100%');
        }
        (new SettingsService())->set(self::key($destination), (string) $bp);
    }

    /**
     * Whole coins that `$usd` (a decimal string or number, at most 4 decimals) buys for `$destination`: floor(usd x N x percent), by integer
     * arithmetic on 1/10000 dollars (no float). null = no percent set for the destination.
     *
     * @return array{coins: int, rate_n: int, bp: int}|null
     */
    public static function coinsForUsd(string|int|float $usd, string $destination): ?array
    {
        $bp = self::bp($destination);
        if ($bp === null) {
            return null;
        }
        $n = app(CoinRatePort::class)->current();
        $units = self::usdUnits($usd);

        // bcmath: dollars x N x percent can pass 2^63 for a large amount, and a wrapped integer would be a wrong price
        $coins = bcdiv(bcmul(bcmul((string) $units, (string) $n, 0), (string) $bp, 0), '100000000', 0);
        if (bccomp($coins, (string) PHP_INT_MAX) > 0) {
            throw new \InvalidArgumentException('the amount is too large to convert');
        }

        return ['coins' => (int) $coins, 'rate_n' => $n, 'bp' => $bp];
    }

    /** coins per 1 USD for the destination (N x percent), the figure the old "withdrawal rate" settings used to hold; null when none is set */
    public static function coinsPerUsd(string $destination): ?float
    {
        $bp = self::bp($destination);

        return $bp === null ? null : app(CoinRatePort::class)->current() * $bp / 10000;
    }

    /**
     * Whole coins that `$diamonds` buy and the diamonds they cost (the rest stays with the user): coins = floor(diamonds x percent), cost = the least
     * diamonds that buy exactly those coins (never more than offered).
     *
     * @return array{coins: int, cost: int, rate_n: int, bp: int}|null null = no percent set
     */
    public static function diamondQuote(int $diamonds): ?array
    {
        $bp = self::bp(self::DIAMOND);
        if ($bp === null) {
            return null;
        }
        if ($diamonds < 0) {
            throw new \InvalidArgumentException('a number of diamonds is not negative');
        }
        // bcmath: diamonds x basis points passes 2^63 from ~9.2e14 diamonds, and a wrapped integer would be a wrong (even negative) price; the coins and the cost never pass the diamonds, so they fit back
        $coins = (int) bcdiv(bcmul((string) $diamonds, (string) $bp, 0), '10000', 0);
        $cost = $coins === 0 ? 0 : (int) bcdiv(bcadd(bcmul((string) $coins, '10000', 0), (string) ($bp - 1), 0), (string) $bp, 0);

        return ['coins' => $coins, 'cost' => min($cost, $diamonds), 'rate_n' => app(CoinRatePort::class)->current(), 'bp' => $bp];
    }

    /** the fewest diamonds that buy one coin at the percent, null when none is set */
    public static function minDiamonds(): ?int
    {
        $bp = self::bp(self::DIAMOND);

        return $bp === null ? null : intdiv(10000 + $bp - 1, $bp);
    }

    /** @return int dollars in 1/10000 units from a decimal string/number, truncated (a sub-unit fraction is not money) */
    private static function usdUnits(string|int|float $usd): int
    {
        if (is_float($usd)) {
            $usd = number_format($usd, 4, '.', '');
        }
        $usd = (string) $usd;
        if (preg_match('/^(\d{1,12})(?:\.(\d{1,}))?\z/', $usd, $m) !== 1) {
            throw new \InvalidArgumentException('an amount of dollars is a non-negative decimal number');
        }

        return (int) $m[1] * 10000 + (int) str_pad(substr($m[2] ?? '', 0, 4), 4, '0');
    }
}
