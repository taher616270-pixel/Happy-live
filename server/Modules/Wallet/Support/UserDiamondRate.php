<?php

namespace Modules\Wallet\Support;

/**
 * The exchange of user diamonds for coins is a PERCENT of the coin price N (a diamond is worth 1/N dollars; 10,000 diamonds at 80% = 8,000 coins), kept
 * with the other conversion rates in ConvertRates (setting `convert_pct_diamond`, basis points, 0.01%..100%). This class stays as the exchange's own
 * door onto it: the callers ask for the price they used to ask for. A server with no percent has no price and the exchange is closed until the
 * administrator sets one on the settings page's Conversion tab.
 */
final class UserDiamondRate
{
    public const KEY = 'convert_pct_diamond';

    /** the fewest diamonds that buy one coin (what the old "diamonds per coin" price meant at its least); null = no percent set, the exchange is closed */
    public static function perCoin(): ?int
    {
        return ConvertRates::minDiamonds();
    }

    /**
     * Whole coins that $diamonds buy and the diamonds they cost (the rest stays with the user). `$rate` is only kept so a caller that passes the
     * old price keeps working: the percent of the settings is what prices.
     *
     * @return array{coins: int, cost: int, rate_n: int, bp: int}
     */
    public static function quote(int $diamonds, ?int $rate = null): array
    {
        return ConvertRates::diamondQuote($diamonds) ?? throw new \LogicException('the diamond exchange has no percent set');
    }
}
