<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The balances of a deleted account, given up before the account is removed for good (`users:delete-trashed-users` asks through the call `wallet.forfeit_account`).
 * By owner decision (11-13) a deleted account that comes back comes back with zero: the give-up is at the deletion, so there is no restore period to wait for here.
 * Each of the three things the account holds is written to the ledger as `burn_forfeit` (its own operation, a profit of the app by owner decision) and set to zero
 * in the same transaction:
 *   - coins (users.coin_balance),
 *   - user diamonds (users.exchange_diamonds): the count is always written to the diamond log, valued at diamonds / N dollars on the day when that is 0.0001 USD or more,
 *   - the dollar wallet balance (users_wallets.balance; a withdrawal already held in pending_amount is not touched).
 * It refuses a live account. A second run finds zero and writes nothing. The lines are written by ForfeitCall::record with the key `forfeit:<user>:<round>:wallet:<thing>`, the
 * very key the call `wallet.record_forfeit` uses: a balance the call already recorded is the same line here (replay), never a second one. A failure anywhere rolls back
 * everything of this account (the caller keeps the account for the next run).
 *
 * This is the wallet's own writer of those balances (the raw UPDATEs below are the ledger's business, not a feature's).
 */
final class AccountForfeit
{
    /**
     * The wallet's settler of a deleted user (registered on AccountForfeiters, subject user, default priority): what AccountForfeit gave up, in the shape the port wants.
     *
     * @return list<array{kind: string, unit: string, amount: int|string}>
     */
    public static function settle(int $userId, string $actor = 'admin'): array
    {
        $given = self::forfeit($userId);
        $rows = [];
        if ($given['coins'] > 0) {
            $rows[] = ['kind' => 'coins', 'unit' => 'coins', 'amount' => $given['coins']];
        }
        if ($given['diamonds'] > 0) {
            $rows[] = ['kind' => 'user_diamonds', 'unit' => 'diamonds', 'amount' => $given['diamonds']];
        }
        if (bccomp($given['dollars'], '0', 2) > 0) {
            $rows[] = ['kind' => 'dollars', 'unit' => 'usd', 'amount' => $given['dollars']];
        }

        return $rows;
    }

    /** @return array{coins: int, diamonds: int, dollars: string} what was given up */
    public static function forfeit(int $userId): array
    {
        return DB::transaction(function () use ($userId): array {
            $row = DB::table('users')->where('id', $userId)->lockForUpdate()->first(['id', 'deleted_at', 'coin_balance', 'exchange_diamonds']);
            if ($row === null) {
                return ['coins' => 0, 'diamonds' => 0, 'dollars' => '0.00'];
            }
            $user = User::withTrashed()->find($userId);
            // a delete that is settling now (the settler runs before deleted_at is written) or an account already deleted; a live account is never given up
            if ($user === null || ($user->deleted_at === null && app(\App\Support\Account\AccountForfeiters::class)->deletingUser($userId) === null)) {
                throw new \LogicException('a live account is never given up');
            }

            $coins = max(0, (int) $row->coin_balance);
            $diamonds = max(0, (int) $row->exchange_diamonds);
            $wallet = DB::table('users_wallets')->where('user_id', $userId)->lockForUpdate()->first(['id', 'balance', 'cut_amount', 'pending_amount']);
            // what the account HOLDS is balance - cut_amount (what already left for good stays out of the pot: DollarReconciliation counts the same), never the whole balance column
            $dollarUnits = $wallet === null ? 0 : max(0, (int) round(((float) $wallet->balance - (float) $wallet->cut_amount) * 10000));
            $orphanHold = $wallet !== null && (float) $wallet->pending_amount != 0.0;
            if ($coins === 0 && $diamonds === 0 && $dollarUnits === 0 && ! $orphanHold) {
                return ['coins' => 0, 'diamonds' => 0, 'dollars' => '0.00'];
            }

            $now = now();
            if ($coins > 0) {
                DB::table('users')->where('id', $userId)->update(['coin_balance' => 0, 'updated_at' => $now]);
                ForfeitCall::record($userId, 'wallet', 'coins', 'coins', $coins);
            }
            if ($diamonds > 0) {
                DB::table('users')->where('id', $userId)->update(['exchange_diamonds' => 0, 'updated_at' => $now]);
                ForfeitCall::record($userId, 'wallet', 'user_diamonds', 'diamonds', $diamonds);
            }
            if ($dollarUnits > 0) {
                // the pot is emptied down to what was paid out (balance = cut_amount) and a hold nobody can decide any more (its request was cancelled, or its add-on is gone) goes with it
                DB::update('UPDATE users_wallets SET balance = cut_amount, pending_amount = 0, updated_at = ? WHERE id = ?', [$now, $wallet->id]);
            } elseif ($orphanHold) {
                // nothing is given up (balance is not above cut_amount): the pot is never RAISED to cut_amount, only the hold nobody can decide goes
                DB::update('UPDATE users_wallets SET pending_amount = 0, updated_at = ? WHERE id = ?', [$now, $wallet->id]);
            }
            if ($dollarUnits > 0) {
                ForfeitCall::record($userId, 'wallet', 'dollars', 'usd', $dollarUnits);
            }

            return ['coins' => $coins, 'diamonds' => $diamonds, 'dollars' => number_format($dollarUnits / 10000, 2, '.', '')];
        });
    }
}
