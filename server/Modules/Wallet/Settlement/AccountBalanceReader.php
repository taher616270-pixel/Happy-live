<?php

declare(strict_types=1);

namespace Modules\Wallet\Settlement;

/**
 * What the ledger engine tells feature:remove about a feature's ledger account (pool.<slug>.<name>). The ledger
 * owner binds the real reader when the account engine exists; until then every balance is unknown, and unknown
 * is never treated as zero.
 */
interface AccountBalanceReader
{
    /** @return int|null the balance in the account's smallest unit; null = this reader cannot say */
    public function balance(string $accountId): ?int;
}
