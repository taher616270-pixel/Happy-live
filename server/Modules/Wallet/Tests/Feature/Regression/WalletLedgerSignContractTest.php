<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Concerns\EnforcesLedgerContract;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Exceptions\LedgerContractException;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * W3 - wallet_logs and users_wallets tell the same story, always.
 *
 * Target:
 *   Modules/Wallet/Concerns/ManagesLedgerWallet.php              (credit / payout / hold / settle)
 *   Modules/UsersWallet/Helpers/WalletHelper.php    (createWithdrawal inline hold)
 *   Modules/Wallet/Services/UserWalletService.php              (add / cut)
 *   Modules/UsersWallet/Concerns/EnforcesLedgerContract.php   (the guard)
 *
 * Where these numbers come from
 * -----------------------------
 * A read-only sweep of the five live installs on 2026-09-15 compared, per
 * wallet, `balance - cut_amount - pending_amount` against `SUM(amount)` of that
 * wallet's log rows. Eleven wallets disagreed: 4 on one client, 4 on another, 3 on
 * meow-demo. Every cent of it was a bad ROW, not a bad balance - nothing was
 * lost or created. Six writers were responsible, and each case below reproduces
 * one of them with the exact figures found in production, so a regression
 * surfaces as the same number that was chased down by hand.
 *
 * The invariant being defended, stated once:
 *
 *      SUM(wallet_logs.amount) == balance - cut_amount - pending_amount
 *
 * Scope note
 * ----------
 * The guard hooks Eloquent's creating/updating events, so it covers every
 * writer that goes through the WalletLog model - which is all twenty-two of
 * them. A raw DB::table('wallet_logs')->insert() bypasses Eloquent events
 * entirely and is NOT covered; that is a deliberate limit, not an oversight
 * (the fixtures in the sibling QA tests rely on it), and one case below pins it
 * down so nobody mistakes the guard for a database constraint.
 */
class WalletLedgerSignContractTest extends RegressionTestCase
{
    /** available = balance - cut_amount - pending_amount, as the app computes it. */
    private function available(int $userId): string
    {
        $w = UserWallet::where('user_id', $userId)->first();

        return number_format((float) wallet_available_by_wallet($w), 2, '.', '');
    }

    private function logSum(int $userId): string
    {
        return number_format((float) WalletLog::where('user_id', $userId)->sum('amount'), 2, '.', '');
    }

    /** THE invariant. Every case below ends here. */
    private function assertLedgerBalances(int $userId, string $expectedAvailable, string $because): void
    {
        $this->assertSame($expectedAvailable, $this->available($userId), $because . ' (available)');
        $this->assertSame(
            $this->available($userId),
            $this->logSum($userId),
            $because . ' - SUM(wallet_logs.amount) must equal available'
        );
    }

    /** Invoke the private WalletHelper::addBalance, as the sibling wallet tests do. */
    private function credit(int $userId, string $amount, string $type = 'user', ?string $opId = null): void
    {
        $m = new \ReflectionMethod(WalletHelper::class, 'addBalance');
        $m->setAccessible(true);
        $m->invoke(null, $userId, $amount, $type, null, $opId);
    }

    // (1) payout - the largest latent gap. No live install had written one yet,
    //     so the next salary run would have opened a 2x hole on every person
    //     paid in that run, all at once.

    public function test_payout_is_logged_as_a_negative_movement_of_available(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '100.00', 'user', 'w3-payout-credit');

        WalletHelper::adjustPaid($user->id, 100.00, 'user', null);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame('100.00', number_format((float) $wallet->balance, 2, '.', ''), 'A payout never touches balance.');
        $this->assertSame('100.00', number_format((float) $wallet->cut_amount, 2, '.', ''), 'A payout is recorded in cut_amount.');

        $log = WalletLog::where('user_id', $user->id)->where('operation', 'payout')->firstOrFail();
        $this->assertSame('-100.00', number_format((float) $log->amount, 2, '.', ''),
            'Raising cut_amount by 100 LOWERS available by 100; the row must say -100.00, not +100.00.');
        $this->assertSame('100.00', number_format((float) $log->before_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $log->after_amount, 2, '.', ''));

        $this->assertLedgerBalances($user->id, '0.00', 'Credit 100 then pay out 100');
    }

    // (2) payout_reversed - CONFIRMED LIVE on a client wallet: four
    //     rows on 2026-09-14 totalling -39.00 where available had risen by
    //     +39.00, i.e. a 78.00 gap out of four small refunds.

    public function test_payout_reversal_is_logged_as_a_positive_movement_of_available(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '100.00', 'user', 'w3-rev-credit');
        WalletHelper::adjustPaid($user->id, 39.00, 'user', null);

        $this->assertSame('61.00', $this->available($user->id));

        // The four client refunds, to the cent and in order.
        foreach ([36.00, 1.00, 1.00, 1.00] as $i => $refund) {
            WalletHelper::adjustPaid($user->id, -$refund, 'user', 100 + $i);
        }

        $reversals = WalletLog::where('user_id', $user->id)->where('operation', 'payout_reversed')->orderBy('id')->get();
        $this->assertCount(4, $reversals);
        $this->assertSame(
            '39.00',
            number_format((float) $reversals->sum('amount'), 2, '.', ''),
            'Money handed back raises available, so the rows are POSITIVE. A client stored -39.00 for exactly this.'
        );

        $this->assertLedgerBalances($user->id, '100.00', 'Pay out 39 then refund all 39');
    }

    /** The reversal clamp must survive the sign change: never return more than was paid. */
    public function test_reversal_cannot_return_more_than_was_actually_paid(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '100.00', 'user', 'w3-clamp-credit');
        WalletHelper::adjustPaid($user->id, 10.00, 'user', null);

        WalletHelper::adjustPaid($user->id, -999.00, 'user', null);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame('0.00', number_format((float) $wallet->cut_amount, 2, '.', ''),
            'cut_amount must clamp at zero, never go negative and invent spendable money.');
        $this->assertLedgerBalances($user->id, '100.00', 'Over-large reversal clamps to the 10.00 actually paid');
    }

    // (3) the hold - CONFIRMED LIVE on meow-demo wallet 7 (user 46): two open
    //     10.00 holds logged +20.00 against a wallet whose available had
    //     dropped by 20.00 - a 40.00 gap out of 20.00 of real money.

    public function test_hold_lowers_available_and_is_logged_negative(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '39.28', 'user', 'w3-hold-credit'); // the demo wallet's real balance

        WalletHelper::reserve($user->id, 10.00, 'salary_transaction', 1);
        WalletHelper::reserve($user->id, 10.00, 'salary_transaction', 2);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame('20.00', number_format((float) $wallet->pending_amount, 2, '.', ''));

        $holds = WalletLog::where('user_id', $user->id)->where('operation', 'withdrawal_pending')->get();
        $this->assertSame('-20.00', number_format((float) $holds->sum('amount'), 2, '.', ''),
            'A hold puts money out of reach the moment it is placed.');

        $this->assertLedgerBalances($user->id, '19.28', 'Two 10.00 holds against 39.28');
    }

    public function test_hold_then_refused_settlement_nets_to_zero(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '50.00', 'user', 'w3-refuse-credit');

        WalletHelper::reserve($user->id, 20.00, 'salary_transaction', 7);
        $this->assertLedgerBalances($user->id, '30.00', 'While the hold stands');

        WalletHelper::settleReservation($user->id, 20.00, false, 'salary_transaction', 7);

        $this->assertLedgerBalances($user->id, '50.00', 'A refused hold gives the money back in full');
        $this->assertSame(
            '0.00',
            number_format(
                (float) WalletLog::where('user_id', $user->id)
                    ->whereIn('operation', ['withdrawal_pending', 'withdrawal_released'])
                    ->sum('amount'),
                2, '.', ''
            ),
            'hold + release must cancel exactly.'
        );
    }

    public function test_hold_then_approved_settlement_charges_once_not_twice(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '50.00', 'user', 'w3-approve-credit');

        WalletHelper::reserve($user->id, 20.00, 'salary_transaction', 8);
        WalletHelper::settleReservation($user->id, 20.00, true, 'salary_transaction', 8);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame('20.00', number_format((float) $wallet->cut_amount, 2, '.', ''));

        $settle = WalletLog::where('user_id', $user->id)->where('operation', 'payout')->firstOrFail();
        $this->assertSame('0.00', number_format((float) $settle->amount, 2, '.', ''),
            'The -20.00 was taken when the hold was placed; settling moves it pending->cut and takes nothing '
            . 'more. Logging -20.00 again here would charge the ledger twice for one withdrawal.');

        $this->assertLedgerBalances($user->id, '30.00', 'Hold 20 then approve it');
    }

    // (4) add / cut - the fourteen writers that were already right. Locked in so
    //     the sign unification did not quietly alter them.

    public function test_credit_and_cut_keep_their_exact_previous_behaviour(): void
    {
        $user = $this->makeUser();

        \Modules\Wallet\Services\UserWalletService::storeTransaction($user->id, 'add', 8.00, 'user', null, null, 'charge');
        \Modules\Wallet\Services\UserWalletService::storeTransaction($user->id, 'cut', 3.00, 'user_transaction', null, null, 'charge');

        $add = WalletLog::where('user_id', $user->id)->where('operation', 'add')->firstOrFail();
        $cut = WalletLog::where('user_id', $user->id)->where('operation', 'subtract')->firstOrFail();

        $this->assertSame('8.00', number_format((float) $add->amount, 2, '.', ''));
        $this->assertSame('-3.00', number_format((float) $cut->amount, 2, '.', ''),
            'subtract rows have ALWAYS been stored negative - the two comments claiming otherwise were wrong, '
            . 'and following them produced a false alarm on wallets that were fine.');

        $this->assertLedgerBalances($user->id, '5.00', 'Add 8 then cut 3');
    }

    /**
     * A downward salary correction is a NEGATIVE 'add'. A client holds 26 of these,
     * the largest -200.46. The guard must not reject them: the sign belongs to
     * the arithmetic, not to the label.
     */
    public function test_negative_credit_is_allowed_and_stays_negative(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '1100.00', 'user', 'w3-neg-1');
        $this->credit($user->id, '-200.46', 'user', 'w3-neg-2');

        $correction = WalletLog::where('user_id', $user->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame('add', $correction->operation);
        $this->assertSame('-200.46', number_format((float) $correction->amount, 2, '.', ''));

        $this->assertLedgerBalances($user->id, '899.54', 'The exact client correction');
    }

    // (5) the guard itself

    public function test_guard_rejects_a_row_whose_amount_contradicts_its_before_after(): void
    {
        $user = $this->makeUser();
        $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);

        $this->expectException(LedgerContractException::class);

        // The exact shape the old payout path wrote: available fell 100 -> 0
        // while the row claimed +100.00.
        WalletLog::create([
            'wallet_id'     => $wallet->id,
            'user_id'       => $user->id,
            'amount'        => 100.00,
            'operation'     => 'payout',
            'type'          => 'user',
            'before_amount' => 100.00,
            'after_amount'  => 0.00,
        ]);
    }

    public function test_guard_refuses_to_let_a_ledger_row_be_rewritten(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '25.00', 'user', 'w3-append-only');

        $log = WalletLog::where('user_id', $user->id)->firstOrFail();

        $this->expectException(LedgerContractException::class);

        // Precisely what approve()/reject() used to do - and because their
        // lookup was not scoped to the wallet, the row they rewrote could belong
        // to a DIFFERENT user (SalaryTransactionController writes
        // operation='withdrawal_pending' with related_id = a USER id, so
        // approving withdrawal #7 could land on the open hold of user 7).
        $log->update(['amount' => 9999.00, 'operation' => 'add']);
    }

    public function test_guard_accepts_a_correctly_shaped_row(): void
    {
        $user = $this->makeUser();
        $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);

        $log = WalletLog::create([
            'wallet_id'     => $wallet->id,
            'user_id'       => $user->id,
            'amount'        => -100.00,
            'operation'     => 'payout',
            'type'          => 'user',
            'before_amount' => 100.00,
            'after_amount'  => 0.00,
        ]);

        $this->assertTrue($log->exists, 'A row that agrees with its own before/after must be accepted.');
    }

    /**
     * Documented limit: the guard is an Eloquent model event, so a raw query
     * builder insert goes straight past it. Stated as a test so the boundary is
     * a fact in the suite rather than a footnote - if this ever needs closing,
     * it wants a CHECK constraint or a trigger, not another model hook.
     */
    public function test_guard_does_not_cover_raw_query_builder_inserts(): void
    {
        $user = $this->makeUser();
        $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);

        DB::table('wallet_logs')->insert([
            'wallet_id'     => $wallet->id,
            'user_id'       => $user->id,
            'amount'        => 100.00,
            'operation'     => 'payout',
            'type'          => 'user',
            'before_amount' => 100.00,
            'after_amount'  => 0.00,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $this->assertSame(1, WalletLog::where('user_id', $user->id)->count(),
            'Raw builder inserts bypass Eloquent events by design; the guard protects the twenty-two '
            . 'application writers, all of which go through the model.');
    }

    /** The guard must be wired to the model, not merely present in the tree. */
    public function test_guard_is_actually_wired_to_the_wallet_log_model(): void
    {
        $this->assertContains(
            EnforcesLedgerContract::class,
            class_uses_recursive(WalletLog::class),
            'WalletLog must use EnforcesLedgerContract, or every writer is unguarded again.'
        );
    }
}
