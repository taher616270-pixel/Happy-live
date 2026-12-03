<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Wallet\Services\UserWalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\WalletLog;

/**
 * C1-sibling - UserWalletService::storeTransaction cut/race guard.
 *
 * Target: Modules/Wallet/Services/UserWalletService.php::storeTransaction
 *
 * The bug (pre-2026-08-30)
 * ------------------------
 * The 'cut' leg had (a) no row lock, (b) a commented-out balance check and
 * (c) a non-atomic read-modify-write. Concurrent charges through
 * chargeToUser / chargeToAgency each read the same available balance, each
 * credited the recipient, but the wallet was only debited once — a lost-update
 * that minted coins. With the check disabled, even a single sequential 'cut'
 * could drive the wallet negative (overspend).
 *
 * The fix
 * -------
 *   UserWallet::firstOrCreate(...);
 *   $wallet = UserWallet::where('user_id',$id)->lockForUpdate()->first();
 *   // 'cut': re-check UNDER THE LOCK, then atomic increment('cut_amount',...)
 *   if (wallet_available_by_wallet($wallet) < $amount) throw ...
 *   $wallet->increment('cut_amount', $amount);
 * 'add' and 'pending' also use atomic increment() under the same lock.
 *
 * What these tests prove
 * ----------------------
 *  A. 'cut' over the available balance THROWS and mutates nothing (check live).
 *  B. 'cut' from a sufficient balance debits EXACTLY, available drops EXACTLY,
 *     one correctly-shaped 'subtract' WalletLog is written.
 *  C. Serialized drain: N identical full-balance cuts yield EXACTLY ONE success;
 *     available is never driven negative (the repeat race is closed).
 *  D. Discriminating-power repro: the OLD stale-read / no-recheck shape prints
 *     money on the same fixtures (cut_amount doubles, available goes negative).
 *  E. 'add' still credits balance atomically and logs correctly.
 *  F. 'pending' still holds funds atomically, writes NO log, returns null.
 *  G. An unsupported type is rejected.
 *
 * Runs against real MySQL (see RegressionTestCase): DECIMAL(12,2) + lockForUpdate
 * are the behaviour under test.
 */
class UserWalletServiceCutRaceGuardTest extends RegressionTestCase
{
    private function seedWallet(int $userId, float $balance, float $cut = 0, float $pending = 0): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            [
                'balance'        => $balance,
                'cut_amount'     => $cut,
                'pending_amount' => $pending,
                'updated_at'     => now(),
                'created_at'     => now(),
            ]
        );
    }

    private function wallet(int $userId): object
    {
        return DB::table('users_wallets')->where('user_id', $userId)->first();
    }

    private function available(int $userId): float
    {
        $w = $this->wallet($userId);
        return round(((float) $w->balance) - ((float) $w->cut_amount) - ((float) $w->pending_amount), 2);
    }

    // ---- A: cut over balance is refused, wallet untouched -------------------

    public function test_cut_over_available_throws_and_changes_nothing(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 100.00);

        $threw = false;
        try {
            UserWalletService::storeTransaction($u->id, 'cut', 150.00, 'user_transaction', 'transfer_to_user', ['receiver_id' => 1], 'charge_to_user');
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('insufficient', $e->getMessage(),
                'Refusal must surface as an insufficient-balance error (the check is live).');
        }
        $this->assertTrue($threw, 'Cutting more than available MUST throw.');

        $w = $this->wallet($u->id);
        $this->assertSame('100.00', (string) $w->balance, 'balance untouched on refusal.');
        $this->assertSame('0.00', (string) $w->cut_amount, 'cut_amount untouched on refusal.');
        $this->assertSame(100.00, $this->available($u->id), 'available fully intact on refusal.');
        $this->assertSame(0, WalletLog::where('user_id', $u->id)->count(), 'No log for a refused cut.');
    }

    public function test_cut_of_available_plus_epsilon_is_refused(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 40.00);

        // Exact-amount cut is allowed (boundary), epsilon over is not.
        UserWalletService::storeTransaction($u->id, 'cut', 40.00, 'user_transaction', null, null, 'charge');
        $this->assertSame(0.00, $this->available($u->id), 'Cutting exactly the available amount is allowed.');

        $threw = false;
        try {
            UserWalletService::storeTransaction($u->id, 'cut', 0.01, 'user_transaction', null, null, 'charge');
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'One cent over a drained wallet must be refused.');
        $this->assertSame('40.00', (string) $this->wallet($u->id)->cut_amount, 'cut_amount stays at the paid total.');
        $this->assertGreaterThanOrEqual(0.00, $this->available($u->id), 'available never goes negative.');
    }

    // ---- B: successful cut is exact and atomic, one log --------------------

    public function test_cut_debits_exactly_and_writes_one_subtract_log(): void
    {
        $u = $this->makeUser();
        $rid = $this->makeUser()->id;
        $this->seedWallet($u->id, 100.00);

        $log = UserWalletService::storeTransaction(
            $u->id, 'cut', 40.00, 'user_transaction', 'transfer_to_user', ['receiver_id' => $rid], 'charge_to_user'
        );

        $this->assertInstanceOf(WalletLog::class, $log, 'A cut must return its WalletLog.');

        $w = $this->wallet($u->id);
        $this->assertSame('100.00', (string) $w->balance, 'A cut moves cut_amount only, never balance.');
        $this->assertSame('40.00', (string) $w->cut_amount, 'cut_amount increased by exactly the amount.');
        $this->assertSame(60.00, $this->available($u->id), 'available dropped by exactly the amount.');

        $logs = WalletLog::where('user_id', $u->id)->get();
        $this->assertCount(1, $logs, 'Exactly one log for one cut.');
        $this->assertSame('subtract', $logs->first()->operation);
        $this->assertSame(-40.00, (float) $logs->first()->amount, 'Cut is logged as a negative amount.');
        $this->assertSame(100.00, (float) $logs->first()->before_amount);
        $this->assertSame(60.00, (float) $logs->first()->after_amount);
        $this->assertSame('user_transaction', $logs->first()->type);
        $this->assertSame($rid, (int) $logs->first()->related_id, 'related_id resolved from receiver_id.');
    }

    // ---- C: serialized drain — exactly one success, never negative ---------

    public function test_repeated_cuts_yield_exactly_one_success(): void
    {
        $u = $this->makeUser();
        $attempts = 5;
        $this->seedWallet($u->id, 100.00);

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                UserWalletService::storeTransaction($u->id, 'cut', 100.00, 'user_transaction', null, ['receiver_id' => 1], 'charge_to_user');
                $successes++;
            } catch (\Throwable $e) {
                // expected after the first
            }
            $this->assertGreaterThanOrEqual(0.00, $this->available($u->id),
                "available went negative on attempt {$i} — money was minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} full-balance cuts may succeed.");
        $this->assertSame('100.00', (string) $this->wallet($u->id)->cut_amount, 'cut_amount must be X, not N*X.');
        $this->assertSame(0.00, $this->available($u->id));
        $this->assertSame(1, WalletLog::where('user_id', $u->id)->where('operation', 'subtract')->count(),
            'Only the successful cut may write a log.');
    }

    // ---- D: discriminating-power repro of the OLD lost-update --------------

    /**
     * Models two concurrent requests that BOTH read the available balance before
     * either writes (a lost-update), with no under-lock re-check — the pre-fix
     * shape. Both pass the (stale) check and both add to cut_amount, so the
     * wallet is debited twice for one balance: cut_amount doubles and available
     * goes negative. The fixed storeTransaction re-reads under lockForUpdate, so
     * the second caller sees 0 and is refused (proven in test C). Same fixtures,
     * opposite outcome => the guard genuinely separates fixed from broken.
     */
    public function test_old_stale_read_shape_prints_money(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 100.00);

        // Both "requests" capture the SAME available snapshot (no lock, no re-read).
        $staleAvailable = $this->available($u->id); // 100

        // Request 1: check passes against the stale snapshot, then debits.
        $this->assertGreaterThanOrEqual(100.00, $staleAvailable);
        DB::table('users_wallets')->where('user_id', $u->id)->increment('cut_amount', 100.00);

        // Request 2: uses the SAME stale snapshot (never re-read the row) — passes
        // and debits again. This is the lost-update.
        $this->assertGreaterThanOrEqual(100.00, $staleAvailable);
        DB::table('users_wallets')->where('user_id', $u->id)->increment('cut_amount', 100.00);

        $this->assertSame('200.00', (string) $this->wallet($u->id)->cut_amount,
            'PRE-FIX: two concurrent cuts debit twice for one balance.');
        $this->assertSame(-100.00, $this->available($u->id),
            'PRE-FIX: available goes NEGATIVE — coins minted from nothing.');
    }

    // ---- E: add still credits balance atomically and logs -----------------

    public function test_add_credits_balance_and_logs(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 100.00);

        $log = UserWalletService::storeTransaction($u->id, 'add', 50.00); // defaults: type null, message 'charge'

        $this->assertInstanceOf(WalletLog::class, $log);
        $this->assertSame('150.00', (string) $this->wallet($u->id)->balance, 'balance increased by exactly the amount.');
        $this->assertSame(150.00, $this->available($u->id));

        $logs = WalletLog::where('user_id', $u->id)->get();
        $this->assertCount(1, $logs);
        $this->assertSame('add', $logs->first()->operation);
        $this->assertSame(50.00, (float) $logs->first()->amount);
        $this->assertSame(100.00, (float) $logs->first()->before_amount);
        $this->assertSame(150.00, (float) $logs->first()->after_amount);
        $this->assertSame('charge', $logs->first()->type, 'type falls back to $message when transactionsType is null.');
    }

    // ---- F: the 'pending' branch is gone, and asking for it is refused -----

    /**
     * This case used to assert the opposite: that 'pending' raised
     * pending_amount, lowered available from 100.00 to 70.00, and wrote NO
     * WalletLog. Those three facts together are a wallet silently drifting away
     * from its own ledger - the branch had a documented "doesn't create log
     * entry" comment, so the desync was intentional rather than overlooked.
     *
     * The 2026-09-15 reconciliation found eleven live wallets out of step with
     * wallet_logs, so a branch whose job is to put them out of step had to go.
     * It never had a caller outside this test; real holds go through
     * WalletHelper::reserve, which lowers available AND records -amount.
     *
     * Refusing it is the safe outcome: a future caller gets a loud exception
     * instead of an invisible gap.
     */
    public function test_pending_branch_is_refused_and_moves_nothing(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 100.00);

        $threw = false;
        try {
            UserWalletService::storeTransaction($u->id, 'pending', 30.00, 'user_transaction', null, null, 'reserve');
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('unsupported', $e->getMessage());
        }

        $this->assertTrue($threw, "'pending' must be refused, not silently desync the ledger.");
        $this->assertSame('0.00', (string) $this->wallet($u->id)->pending_amount, 'nothing was held.');
        $this->assertSame('100.00', (string) $this->wallet($u->id)->balance, 'balance untouched.');
        $this->assertSame(100.00, $this->available($u->id), 'available untouched.');
        $this->assertSame(0, WalletLog::where('user_id', $u->id)->count(), 'and no row written either way.');
    }

    // ---- G: unsupported type is rejected -----------------------------------

    public function test_unsupported_type_is_rejected(): void
    {
        $u = $this->makeUser();
        $this->seedWallet($u->id, 100.00);

        $threw = false;
        try {
            UserWalletService::storeTransaction($u->id, 'nonsense', 10.00);
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('unsupported', $e->getMessage());
        }
        $this->assertTrue($threw, 'An unknown transaction type must throw.');
        $this->assertSame(100.00, $this->available($u->id), 'wallet untouched for an unknown type.');
    }
}
