<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** where a reward came from: the receive_type written on the granted row, and the key a revoke takes back by (sig B3) */
interface GrantOrigin
{
    public function value(): string;
}
