<?php

declare(strict_types=1);

namespace App\Exceptions;

/** The price of the coin (coins per 1 USD) cannot be answered: the feature that owns the coin is not installed, or it has no rate set. Never replaced by a default. */
class CoinRateUnavailable extends \RuntimeException
{
}
