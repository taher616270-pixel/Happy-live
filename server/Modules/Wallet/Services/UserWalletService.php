<?php

namespace Modules\Wallet\Services;

use Illuminate\Support\Facades\DB;
use Exception;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletLog;

class UserWalletService
{
    /**
     * Store transaction with effect on wallet + transaction classification.
     * Uses users_wallets and wallet_logs tables (Modules\UsersWallet)
     *
     * @param int $userId
     * @param string $type  [add, cut]
     * @param float $amount
     * @param string|null $transactionsType [agency_transaction, user_transaction, etc.]
     * @param string|null $description
     * @param array|string|null $descriptionData
     * @param string $message
     * @return WalletLog|null
     */
    public static function storeTransaction(
        int $userId,
        string $type,
        float $amount,
        ?string $transactionsType = null,
        ?string $description = null,
        $descriptionData = null,
        $message = 'charge'
    ): ?WalletLog {
        return DB::transaction(function () use ($userId, $type, $amount, $transactionsType, $description, $descriptionData, $message) {
            // Get or create wallet (users_wallets table)
            // Ensure the row exists, then lock it FOR UPDATE. Without the lock,
            // concurrent charges read the same balance and each debits once while
            // the recipient is credited N times (lost-update = money printing).
            // Same primitive as WalletHelper::adjustPaid. (C1-sibling fix 2026-08-30)
            UserWallet::firstOrCreate(
                ['user_id' => $userId],
                ['balance' => 0, 'cut_amount' => 0, 'pending_amount' => 0]
            );
            $wallet = UserWallet::where('user_id', $userId)->lockForUpdate()->first();

            // Calculate before amount
            $beforeAmount = wallet_available_by_wallet($wallet);

            // Determine operation and update wallet — atomic increments under the lock
            $operation = null;
            $logAmount = 0;

            switch ($type) {
                case 'add':
                    $wallet->increment('balance', $amount);
                    $operation = 'add';
                    $logAmount = $amount;
                    break;

                // 'pending' removed 2026-09-15: it moved pending_amount (which
                // lowers available) and deliberately wrote NO ledger row, so any
                // caller would have silently desynced the wallet from its log.
                // It had zero callers in the whole codebase; holds belong to
                // WalletHelper::reserve, which logs the movement properly.

                case 'cut':
                    // Re-check available balance UNDER THE LOCK before cutting —
                    // prevents overspend / negative balance / race-driven printing.
                    if (wallet_available_by_wallet($wallet) < $amount) {
                        throw new Exception('Insufficient balance. Available: ' . wallet_available_by_wallet($wallet) . ', Required: ' . $amount);
                    }
                    $wallet->increment('cut_amount', $amount);
                    $operation = 'subtract';
                    // Negative, because raising cut_amount LOWERS available by the same figure.
                    $logAmount = -$amount;
                    break;

                default:
                    throw new Exception("Unsupported wallet transaction type: $type");
            }

            // Create log entry for add/cut operations only
            if ($operation !== null) {
                // `users` and `agencies` have independent auto-increments, so a bare integer is a valid row in either
                // table: keep the discriminator (related_type) next to related_id.
                [$relatedId, $relatedType] = WalletLog::resolveRelated($descriptionData);

                return WalletLog::create([
                    'wallet_id' => $wallet->id,
                    'user_id' => $userId,
                    'amount' => $logAmount, // Signed delta to available: +add, -cut
                    'operation' => $operation,
                    'type' => $transactionsType ?? $message,
                    'before_amount' => $beforeAmount,
                    'after_amount' => wallet_available_by_wallet($wallet),
                    'related_id' => $relatedId,
                    'related_type' => $relatedType,
                ]);
            }

            return null;
        });
    }

    /**
     * recalculateWalletBalance() was removed on 2026-09-15.
     *
     * It rebuilt `balance` and `cut_amount` from wallet_logs using
     * abs($log->amount) and adding every 'add' row to the balance. Both halves
     * of that are wrong on real data:
     *
     *  - An 'add' row is legitimately NEGATIVE — a downward salary correction
     *    lowers the balance and keeps the verb. A client holds 26 such rows, the
     *    largest -200.46. Running this on one user alone would have flipped
     *    -200.46 to +200.46 and invented 400.92 out of nothing.
     *  - It trusted every historical row as a real movement, including the
     *    phantom 'add' rows the old reject path wrote for REFUSED withdrawals
     *    (450.00 of them on one client).
     *
     * It had no route, command or caller — it was a loaded gun left on the
     * table for the next person told to "fix the wallets". The wallet is the
     * authority for what someone has; the ledger explains how they got there,
     * and is now kept honest at write time by
     * Modules\Wallet\Concerns\EnforcesLedgerContract instead of by a
     * rebuild that can only ever be as correct as the worst row it reads.
     */

    /**
     * Validate wallet integrity
     * 
     * @param int $userId
     * @return array ['valid' => bool, 'issues' => array]
     */
    public static function validateWallet(int $userId): array
    {
        $wallet = UserWallet::where('user_id', $userId)->first();
        
        if (!$wallet) {
            return [
                'valid' => false,
                'issues' => ['Wallet not found']
            ];
        }

        $issues = [];

        // Check for negative balance
        if ($wallet->balance < 0) {
            $issues[] = "Negative balance: {$wallet->balance}";
        }

        // Check for negative cut_amount
        if ($wallet->cut_amount < 0) {
            $issues[] = "Negative cut_amount: {$wallet->cut_amount}";
        }

        // Check for negative pending_amount
        if ($wallet->pending_amount < 0) {
            $issues[] = "Negative pending_amount: {$wallet->pending_amount}";
        }

        // Check if cut_amount exceeds balance
        if ($wallet->cut_amount > $wallet->balance) {
            $issues[] = "Cut amount ({$wallet->cut_amount}) exceeds balance ({$wallet->balance})";
        }

        $available = wallet_available_by_wallet($wallet);
        if ($available < 0) {
            $issues[] = "Negative available balance: {$available}";
        }

        return [
            'valid' => empty($issues),
            'issues' => $issues,
            'wallet' => [
                'balance' => $wallet->balance,
                'cut_amount' => $wallet->cut_amount,
                'pending_amount' => $wallet->pending_amount,
                'available' => $available,
            ]
        ];
    }
}