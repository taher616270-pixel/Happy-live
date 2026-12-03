<?php

declare(strict_types=1);

namespace Modules\Wallet\Settlement;

final class NullAccountBalanceReader implements AccountBalanceReader
{
    public function balance(string $accountId): ?int
    {
        return null;
    }
}
