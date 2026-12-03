<?php

namespace Modules\Wallet\Services\Ledger;

/**
 * What CoinCredit::creditWithReceipt tells the caller. `ledgerId` is null only for a type whose ledger line is written
 * by a queued job (the merged types) or when the caller asked for no line. `replayed` is true when the same key was
 * already credited: nothing moved this time and `balanceAfter` is the balance the ORIGINAL credit left.
 */
final class CreditReceipt
{
    public function __construct(
        public readonly int|float $balanceAfter,
        public readonly ?int $ledgerId,
        public readonly bool $replayed,
    ) {
    }
}
