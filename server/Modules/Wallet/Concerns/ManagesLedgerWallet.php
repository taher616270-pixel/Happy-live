<?php

namespace Modules\Wallet\Concerns;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Illuminate\Support\Facades\DB;

/**
 * Shared ledger primitives behind WalletHelper (Modules/UsersWallet) and
 * AgencyWalletHelper (App\Services): lock the wallet row, re-check
 * availability under that lock, mutate balance/cut_amount/pending_amount,
 * and write a before/after log row keyed by operation_key for idempotency.
 *
 * The one rule every row here obeys (unified 2026-09-15, enforced for
 * wallet_logs by Modules\Wallet\Concerns\EnforcesLedgerContract):
 *
 *      before_amount / after_amount are the wallet's AVAILABLE money
 *      (balance - cut_amount - pending_amount), and
 *      amount == after_amount - before_amount.
 *
 * Raising cut_amount or pending_amount LOWERS available, so a payout or a hold is logged with the sign of its movement of
 * available money, not of the column it touches.
 *
 * $walletModel / $logModel / $ownerColumn are the only things that
 * differ between a user wallet (users_wallets / wallet_logs / user_id) and an
 * agency wallet (agency_wallets / agency_wallet_logs / agency_id); every log
 * row still needs its owner column set explicitly since it is not a FK the
 * database enforces.
 */
trait ManagesLedgerWallet
{
    /**
     * Unconditional credit to `balance`, idempotent on (operation_key, type).
     *
     * $extra merges additional columns into the log row (e.g. AgencyWalletHelper
     * passes source_user_id, a column wallet_logs does not have) — a generic
     * extension point so this shared primitive does not need to know about a
     * column that only one of its two callers' tables carries.
     */
    private static function ledgerCredit(string $walletModel, string $logModel, string $ownerColumn, $ownerId, $amount, string $type, $relatedId, ?string $operationId, array $extra = []): void
    {
        $walletModel::firstOrCreate([$ownerColumn => $ownerId]);

        DB::transaction(function () use ($walletModel, $logModel, $ownerColumn, $ownerId, $amount, $type, $relatedId, $operationId, $extra) {
            // Hold the wallet row so the credit is serialized (no lost update) and the
            // idempotency check + write are atomic against concurrent retries.
            $wallet = $walletModel::where($ownerColumn, $ownerId)->lockForUpdate()->first();

            // Idempotency: a given (operation, role) pair is applied at most once.
            // A retry of the same job — or a partial re-run — becomes a no-op instead
            // of a double credit. A unique index on (operation_key, type) is the backstop.
            if ($operationId !== null) {
                $already = $logModel::where('operation_key', $operationId)
                    ->where('type', $type)
                    ->exists();
                if ($already) {
                    return;
                }
            }

            // before/after are AVAILABLE (balance - cut - pending), never a
            // single column — see Modules\Wallet\Concerns\EnforcesLedgerContract.
            // A credit raises balance, so available moves by exactly +$amount
            // and the contract check below is satisfied by construction.
            $before = wallet_available_by_wallet($wallet);
            // DB-side arithmetic on the locked row.
            $wallet->increment('balance', $amount);
            $wallet->refresh();
            $after = wallet_available_by_wallet($wallet);

            $logModel::create(array_merge($extra, [
                'wallet_id' => $wallet->id,
                $ownerColumn => $ownerId,
                'amount' => $amount,
                'operation' => 'add',
                'type' => $type,
                'before_amount' => $before,
                'after_amount' => $after,
                'related_id' => $relatedId,
                'operation_key' => $operationId,
            ]));
        });
    }

    /**
     * Records money leaving the wallet. Positive = payout (checked against
     * available under lock); negative = a reversal, clamped so it can never
     * return more than was actually paid.
     */
    private static function ledgerAdjustPaid(string $walletModel, string $logModel, string $ownerColumn, $ownerId, $amount, string $note, $relatedId): void
    {
        $amount = (float) $amount;
        if ($amount == 0.0) {
            return;
        }

        $walletModel::firstOrCreate([$ownerColumn => $ownerId]);

        DB::transaction(function () use ($walletModel, $logModel, $ownerColumn, $ownerId, $amount, $note, $relatedId) {
            $wallet = $walletModel::where($ownerColumn, $ownerId)->lockForUpdate()->first();

            $before = (float) wallet_available_by_wallet($wallet);

            if ($amount > 0) {
                // A payout cannot exceed what is spendable.
                if (wallet_available_by_wallet($wallet) < $amount) {
                    throw new NotInfMoneyException('Insufficient balance.');
                }
                $applied = $amount;
            } else {
                // A reversal (negative) gives money back by lowering cut_amount,
                // but can never return more than was actually paid — otherwise
                // cut_amount goes negative and invents spendable balance from
                // nothing. Clamp to the paid-out total.
                $applied = max($amount, -((float) $wallet->cut_amount));
            }

            if ($applied == 0.0) {
                return;
            }

            if ($applied > 0) {
                // A payout. cut_amount can legitimately be negative going in
                // (e.g. an earlier reversal correction) — a payout only ever
                // RAISES it by exactly $applied, unconditionally, with no
                // floor. Second adversarial review of meow-live-backend: a floor here silently clamped a negative
                // cut_amount to 0 (balance=100, cut=-50, payout 20 landed at
                // cut=0 instead of -30), logging -20 while available actually
                // moved -50. EnforcesLedgerContract catches that on a user
                // wallet (the payout is refused), but AgencyWalletLog carries
                // no such guard — the agency version passed silently, with 30
                // gone from the ledger and never recovered.
                $wallet->increment('cut_amount', $applied);
            } else {
                // A reversal — the floor belongs ONLY here: it must never
                // give back more than was actually paid. Written into the
                // UPDATE itself (GREATEST), evaluated by MySQL against the
                // row's LIVE value at write time, not the PHP-held one — a
                // guarantee an application-level lock can only approximate.
                // Two concurrent reversals each computing $applied = -20
                // against a cut_amount of 20 now land at GREATEST(20-20,0)=0,
                // then GREATEST(0-20,0)=0: exactly zero either way, lock or
                // no lock.
                $wallet->cut_amount = DB::raw('GREATEST(cut_amount + (' . sprintf('%.2f', $applied) . '), 0)');
                $wallet->save();
            }
            $wallet->refresh();

            // A payout RAISES cut_amount, which LOWERS available by the same
            // figure — so the ledger records -$applied, not +$applied. Writing
            // the cut_amount delta here was the single largest latent gap found
            // in the 2026-09-15 audit: no payout row existed on any of the five
            // installs yet, so the next salary run would have opened a 2x gap on
            // every person paid, all at once. A reversal ($applied < 0) gives
            // money back and is logged positive by the same rule.
            $logModel::create([
                'wallet_id'     => $wallet->id,
                $ownerColumn    => $ownerId,
                'amount'        => -$applied,
                'operation'     => $applied > 0 ? 'payout' : 'payout_reversed',
                'type'          => $note,
                'before_amount' => $before,
                'after_amount'  => wallet_available_by_wallet($wallet),
                'related_id'    => $relatedId,
            ]);
        });
    }

    /**
     * Holds money aside for a withdrawal request that still needs approval.
     * The amount stays in `balance` but is no longer available to spend, so a
     * second request cannot be raised against it.
     */
    private static function ledgerReserve(string $walletModel, string $logModel, string $ownerColumn, $ownerId, $amount, string $note, $relatedId): void
    {
        $amount = (float) $amount;
        // A hold is always a positive claim on the balance. A zero or negative
        // amount would lower pending_amount and inflate what looks spendable,
        // so it is refused outright.
        if ($amount <= 0) {
            throw new NotInfMoneyException('Invalid amount.');
        }

        $walletModel::firstOrCreate([$ownerColumn => $ownerId]);

        DB::transaction(function () use ($walletModel, $logModel, $ownerColumn, $ownerId, $amount, $note, $relatedId) {
            $wallet = $walletModel::where($ownerColumn, $ownerId)->lockForUpdate()->first();

            if (wallet_available_by_wallet($wallet) < $amount) {
                throw new NotInfMoneyException('Insufficient balance.');
            }

            $before = wallet_available_by_wallet($wallet);
            $wallet->increment('pending_amount', $amount);
            $wallet->refresh();

            // A hold takes the money out of reach the moment it is placed, so
            // available drops by $amount now — the ledger says -$amount now and
            // only settles the rest later. (Logging +$amount here put two live
            // demo holds 40.00 out of step with a 20.00 wallet: the gap is
            // twice the hold, once for the wrong sign and once for the move.)
            $logModel::create([
                'wallet_id'     => $wallet->id,
                $ownerColumn    => $ownerId,
                'amount'        => -$amount,
                'operation'     => 'withdrawal_pending',
                'type'          => $note,
                'before_amount' => $before,
                'after_amount'  => wallet_available_by_wallet($wallet),
                'related_id'    => $relatedId,
            ]);
        });
    }

    /**
     * Settles a held amount: approved => it leaves the wallet for good,
     * refused => the hold is simply dropped and the money is spendable again.
     */
    private static function ledgerSettleReservation(string $walletModel, string $logModel, string $ownerColumn, $ownerId, $amount, bool $approved, string $note, $relatedId): void
    {
        $amount = (float) $amount;
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($walletModel, $logModel, $ownerColumn, $ownerId, $amount, $approved, $note, $relatedId) {
            $wallet = $walletModel::where($ownerColumn, $ownerId)->lockForUpdate()->first();
            if (!$wallet) {
                return;
            }

            // Only ever release what is actually held. Settling more than the
            // held amount would drive pending_amount negative and inflate the
            // spendable balance.
            $settle = min($amount, (float) $wallet->pending_amount);
            if ($settle <= 0) {
                return;
            }

            $before = wallet_available_by_wallet($wallet);
            $wallet->decrement('pending_amount', $settle);
            if ($approved) {
                $wallet->increment('cut_amount', $settle);
            }
            $wallet->refresh();
            $after = wallet_available_by_wallet($wallet);

            // Approved: the hold becomes a payout — pending falls and cut rises
            // by the same figure, so available does not move at all; the -$settle
            // was already taken when the hold was placed. The row is still written
            // (with a 0.00 delta) because the history has to show WHEN the money
            // actually left, and its before/after are the proof that this step
            // took nothing further. The verb stays 'payout' so every reader that
            // classifies by label (WalletLogResource, the admin filter) keeps
            // working untouched.
            // Refused: the hold is simply dropped and the money is spendable
            // again, so available rises by $settle.
            $logModel::create([
                'wallet_id'     => $wallet->id,
                $ownerColumn    => $ownerId,
                'amount'        => $approved ? 0 : $settle,
                'operation'     => $approved ? 'payout' : 'withdrawal_released',
                'type'          => $note,
                'before_amount' => $before,
                'after_amount'  => $after,
                'related_id'    => $relatedId,
            ]);
        });
    }
}
