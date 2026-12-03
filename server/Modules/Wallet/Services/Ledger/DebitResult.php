<?php

namespace Modules\Wallet\Services\Ledger;

/**
 * What CoinDebit::charge tells the caller. `replayed` is true when the same key was already spent: nothing moved this
 * time, `balanceAfter` is the balance the ORIGINAL spend left, and the caller must hand back the original result
 * (the family/pack/subscription it already created) instead of creating or granting anything again.
 */
final class DebitResult
{
    public function __construct(
        public readonly int $balanceAfter,
        public readonly bool $replayed,
        public readonly int $ledgerId,
    ) {
    }
}
