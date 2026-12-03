<?php

namespace Modules\Wallet\Services\Ledger;

use Modules\Wallet\Enum\CoinLogType;

/**
 * One coin movement of one user, as the ledger is told of it by CoinCredit / CoinDebit / CoinReclaim / AdminBalanceAdjustment.
 * Immutable. `$class` and `$counterparty` null = what CoinLedgerClasses says of the type and direction.
 */
final class LedgerEntry
{
    public function __construct(
        public readonly int $userId,
        public readonly int $amount,
        public readonly ?int $balanceAfter,
        public readonly CoinLogType $type,
        public readonly ?string $key = null,
        public readonly ?int $legacyLogId = null,
        public readonly ?string $class = null,
        public readonly ?string $counterparty = null,
        public readonly ?string $claimRef = null,
        public readonly ?int $actorAdminId = null,
        public readonly ?int $reversesId = null,
        public readonly ?string $itemName = null,
        public readonly bool $requireLiveAccount = false,
        public readonly ?string $reason = null,
    ) {
    }
}
