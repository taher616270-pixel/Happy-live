<?php

namespace Modules\Wallet\Events;

/**
 * Coins were added to a user's balance by a recharge (a payment gateway, an agent, the admin, a BD, a region).
 * Dispatched by CoinCredit and by nobody else, AFTER the transaction that wrote the ledger line committed, so a listener
 * never sees a recharge that was rolled back. It is not dispatched for a replayed key or for a prize.
 *
 * `ledgerId` is the id of the user_coin_logs line (present even when the caller sent no key): listeners that award
 * levels or badges key their own idempotency on (ledgerId, direction). `amount` is always positive; a taken-back
 * recharge is CoinsRechargeReversed, never a negative amount here.
 */
final class CoinsRecharged
{
    public function __construct(
        public readonly int $userId,
        public readonly int|float $amount,
        public readonly string $type,
        public readonly string $source,
        public readonly int $ledgerId,
        public readonly ?string $idempotencyKey,
        public readonly int|float $balanceAfter,
    ) {
    }
}
