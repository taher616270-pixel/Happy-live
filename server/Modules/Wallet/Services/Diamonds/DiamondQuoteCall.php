<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Diamonds;

use Modules\Wallet\Services\Ledger\LedgerKey;
use Modules\Wallet\Support\ConvertRates;

/**
 * The answer to the feature call `wallet.diamond_quote` (diamonds): the coins that a number of diamonds buy at the price an ordinary user gets
 * for his own (the percent `convert_pct_diamond` of the coin price N), and the diamonds that buy them (the rest stays). It only reads and
 * writes nothing: the caller that pays the coins does it through `wallet.credit_coins` under its own key. A whole number from 0 to
 * LedgerKey::MAX_COINS_PER_CALL (a negative, a float, a string or an amount past the ceiling is refused); null = the administrator set no percent, no price.
 */
final class DiamondQuoteCall
{
    /** @return array{coins: int, cost: int, rate_n: int, bp: int}|null */
    public static function run(mixed $diamonds): ?array
    {
        if (! is_int($diamonds) || $diamonds < 0 || $diamonds > LedgerKey::MAX_COINS_PER_CALL) {
            throw new \InvalidArgumentException('wallet.diamond_quote: the diamonds must be a whole number from 0 to ' . LedgerKey::MAX_COINS_PER_CALL);
        }

        return ConvertRates::diamondQuote($diamonds);
    }
}
