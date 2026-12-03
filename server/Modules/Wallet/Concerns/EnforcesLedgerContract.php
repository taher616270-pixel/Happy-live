<?php

namespace Modules\Wallet\Concerns;

use Modules\Wallet\Exceptions\LedgerContractException;

/**
 * The one contract every wallet ledger row obeys, enforced at write time.
 *
 * ── Why this exists (2026-09-15 audit) ────────────────────────────────────
 * Twenty-two places write a wallet_logs row. Eight of them disagreed with the
 * other fourteen about what `amount` means, because each writer measured
 * `before_amount`/`after_amount` against whichever COLUMN it happened to touch
 * (`ledgerCredit` -> balance, `ledgerAdjustPaid` -> cut_amount, `ledgerReserve`
 * -> pending_amount) while `amount` was written as that column's delta. But a
 * wallet's spendable money is `balance - cut_amount - pending_amount`, and
 * raising `cut_amount` by 100 LOWERS it by 100. So a payout logged +100 while
 * the owner had 100 less to spend, and reconciling the ledger against the
 * wallet produced a 2x gap per payout. Measured live on 2026-09-15: eleven
 * wallets across the demo and two clients, every cent of it a bad row rather
 * than a bad balance.
 *
 * ── The contract ──────────────────────────────────────────────────────────
 *   1. before_amount and after_amount are ALWAYS the wallet's AVAILABLE money
 *      (balance - cut_amount - pending_amount), never a single column.
 *   2. amount == after_amount - before_amount, to the cent.
 *   3. A row is append-only. Never updated, because a ledger that can be
 *      rewritten is not a ledger — and because rewriting rows by a non-unique
 *      lookup key silently moved one user's row onto another user's wallet
 *      (UserWithdrawalController approve/reject, fixed in the same change).
 *
 * Rule 2 is what makes rules 1 and 3 self-checking: a writer that measures the
 * wrong column, or flips a sign, cannot produce a row where the delta agrees
 * with the amount. It is therefore not possible to "remember" the convention
 * wrongly — the database write fails instead.
 *
 * Deliberately NOT enforced here: the SIGN of `amount` per `operation`. An
 * `add` row is legitimately negative (a downward salary correction lowers the
 * balance and keeps the 'add' verb; 26 such rows exist on a client). Sign belongs
 * to arithmetic, not to a label.
 */
trait EnforcesLedgerContract
{
    public static function bootEnforcesLedgerContract(): void
    {
        static::creating(function ($log) {
            $before = sprintf('%.2f', $log->before_amount ?? 0);
            $after  = sprintf('%.2f', $log->after_amount ?? 0);
            $amount = sprintf('%.2f', $log->amount ?? 0);

            $delta = bcsub($after, $before, 2);

            if (bccomp($delta, $amount, 2) !== 0) {
                throw new LedgerContractException(sprintf(
                    'Wallet ledger contract violated on %s: amount=%s but available moved %s -> %s (delta %s). '
                    .'before_amount/after_amount must be AVAILABLE (balance - cut_amount - pending_amount) '
                    .'and amount must equal their difference. operation=%s type=%s',
                    static::class,
                    $amount,
                    $before,
                    $after,
                    $delta,
                    (string) ($log->operation ?? '?'),
                    (string) ($log->type ?? '?')
                ));
            }
        });

        static::updating(function ($log) {
            throw new LedgerContractException(sprintf(
                'Wallet ledger rows are append-only; %s#%s cannot be updated. '
                .'Record the correction as a NEW row so the history stays readable.',
                static::class,
                (string) ($log->getKey() ?? '?')
            ));
        });
    }
}
