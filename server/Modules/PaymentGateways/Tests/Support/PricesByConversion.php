<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Support;

use Modules\Wallet\Support\ConvertRates;

/**
 * The charge screens price a dollar-to-coins charge by the one coin price N times the conversion percent of the destination (ConvertRates), no longer by
 * a `withdrawal_rate_*` setting of its own. A test that wants "R coins per dollar" for a destination sets the percent that gives R at the N now in force
 * (N = 10,000: R = the percent in basis points).
 */
trait PricesByConversion
{
    /** @param  string  $destination  ConvertRates::SELF | USER | AGENT */
    protected function priceByConversion(string $destination, int|float $coinsPerUsd): void
    {
        $n = app(\App\Contracts\CoinRate::class)->current();
        $bp = (int) round($coinsPerUsd * 10000 / $n);
        ConvertRates::set($destination, $bp);
    }
}
