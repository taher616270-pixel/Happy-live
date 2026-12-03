<?php

declare(strict_types=1);

namespace App\Support\NullPorts;

use App\Contracts\CoinRate;
use App\Exceptions\CoinRateUnavailable;

/** Without the feature that owns the coin there is no coin price: every ask fails loudly, nothing is guessed. */
final class NullCoinRate implements CoinRate
{
    public function current(): int
    {
        throw new CoinRateUnavailable('The coin price is not available: the feature that owns the coin is not installed.');
    }
}
