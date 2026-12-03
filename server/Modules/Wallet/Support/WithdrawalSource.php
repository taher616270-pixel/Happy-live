<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Models\User;

/**
 * A pot a withdrawal can be taken from besides the user's own wallet (an agency's wallet, a BD's earnings): what the wallet
 * module asks of a feature without naming the feature's models. A feature registers one from its provider
 * (WithdrawalSources::register); the wallet only knows the key stored on the request ('agency' -> user_withdrawals.agency_id,
 * 'bd' -> user_withdrawals.bd_id).
 *
 * MONEY. reserve() and settle() move money inside the CALLER's transaction (the withdrawal row is already inserted/locked
 * there) and must neither open nor commit one. reserve() throws NotInfMoneyException when the pot cannot cover the amount, which
 * rolls the caller's insert back too; settle() is told the verdict (approved: the hold leaves for good, refused: it is released).
 */
interface WithdrawalSource
{
    public function key(): string;

    /**
     * The id of this source the requesting user may withdraw from, resolved from his own token (never from client input),
     * or null when he may not withdraw from it.
     */
    public function requesterSourceId(User $user): ?int;

    public function reserve(int $sourceId, int|float|string $amount, int $withdrawalId): void;

    public function settle(int $sourceId, int|float|string $amount, bool $approved, int $withdrawalId): void;
}
