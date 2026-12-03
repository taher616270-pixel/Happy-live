<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * PORT (features -> the feature that owns the coin): the one price of the coin, N = how many coins are 1 USD. Every feature that turns coins into dollars or
 * dollars into coins reads it from here (never from a setting of its own, never with a default of its own). The feature that owns the coin binds the real
 * one; a base without it gets NullCoinRate, which refuses to answer (CoinRateUnavailable) instead of inventing a number.
 */
interface CoinRate
{
    /**
     * Coins per 1 USD now, a whole number >= 1.
     *
     * @throws \App\Exceptions\CoinRateUnavailable when the feature that owns the coin is not installed, or it has no rate set
     */
    public function current(): int;
}
