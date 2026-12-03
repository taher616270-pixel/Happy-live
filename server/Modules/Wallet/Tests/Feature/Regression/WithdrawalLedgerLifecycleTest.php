<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\UserWithdrawal;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Helpers\WalletHelper;
use Modules\Wallet\Http\Controllers\Web\UserWithdrawalController;

/**
 * W4 - a withdrawal's whole life stays in step with the wallet, and settling one
 * can never reach another user's ledger row.
 *
 * Target:
 *   Modules/UsersWallet/Http/Controllers/Web/UserWithdrawalController::approve / ::reject
 *   Modules/UsersWallet/Helpers/WalletHelper::createWithdrawal
 *
 * What was wrong (2026-09-15 audit, both confirmed against live client data)
 * -----------------------------------------------------------------------
 *  1. Both settlement paths UPDATED the hold row in place instead of appending.
 *     On reject that turned a hold into an 'add' of the same amount, so a
 *     refused withdrawal read as an incoming credit that never happened:
 *     two wallet_logs rows (+400.00 and +50.00, for two withdrawals) on a client -
 *     450.00 of ledger money against wallets that received none of it.
 *  2. The row was found by `related_id` + operation alone, with no wallet or
 *     user scope. SalaryTransactionController::updateUserSalary also writes
 *     operation='withdrawal_pending' with related_id set to a USER id, so
 *     settling withdrawal #7 could find and overwrite the open salary hold of
 *     user 7 - moving that row onto a different wallet and leaving the host's
 *     pending_amount locked with nothing in the ledger behind it. Latent at
 *     audit time (no such row existed on any of the five installs), reachable
 *     by ordinary use.
 *
 * Both are closed by the same change: the ledger is append-only, so there is no
 * lookup left to get wrong.
 */
class WithdrawalLedgerLifecycleTest extends RegressionTestCase
{
    use \Tests\Concerns\LogsInPanelAdministrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logInPanelAdministrator();
        foreach (['user_withdrawals', 'payment_withdraw_types'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function available(int $userId): string
    {
        $w = UserWallet::where('user_id', $userId)->first();

        return number_format((float) wallet_available_by_wallet($w), 2, '.', '');
    }

    private function logSum(int $userId): string
    {
        return number_format((float) WalletLog::where('user_id', $userId)->sum('amount'), 2, '.', '');
    }

    private function assertLedgerBalances(int $userId, string $expected, string $because): void
    {
        $this->assertSame($expected, $this->available($userId), $because . ' (available)');
        $this->assertSame($this->available($userId), $this->logSum($userId), $because . ' - ledger must agree');
    }

    private function credit(int $userId, string $amount, ?string $opId = null): void
    {
        $m = new \ReflectionMethod(WalletHelper::class, 'addBalance');
        $m->setAccessible(true);
        $m->invoke(null, $userId, $amount, 'user', null, $opId);
    }

    private function withdrawTypeId(): int
    {
        return (int) DB::table('payment_withdraw_types')->insertGetId([
            'name'       => 'QA-WD-' . uniqid(),
            'name_en'    => 'QA withdraw',
            'min_value'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The client scenario, to the cent: 900.00 earned, a 400.00
     * withdrawal requested and then refused. The wallet ends where it started
     * and so must the ledger - the old code left a +400.00 'add' behind.
     */
    public function test_refused_withdrawal_leaves_wallet_and_ledger_both_untouched(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '900.00', 'w4-reject-credit');
        $this->assertLedgerBalances($user->id, '900.00', 'Before the request');

        $withdrawal = WalletHelper::createWithdrawal($user->id, 400.00, $this->withdrawTypeId());
        $this->assertLedgerBalances($user->id, '500.00', 'While the 400.00 request is pending');

        app(UserWithdrawalController::class)->reject($withdrawal->id);

        $this->assertSame('rejected', UserWithdrawal::find($withdrawal->id)->status);
        $this->assertLedgerBalances($user->id, '900.00', 'After the 400.00 request is refused');

        $rows = WalletLog::where('user_id', $user->id)->where('related_id', $withdrawal->id)->orderBy('id')->get();
        $this->assertCount(2, $rows, 'The hold and its release are two rows; the release must not overwrite the hold.');
        $this->assertSame('withdrawal_pending', $rows[0]->operation);
        $this->assertSame('-400.00', number_format((float) $rows[0]->amount, 2, '.', ''));
        $this->assertSame('withdrawal_released', $rows[1]->operation);
        $this->assertSame('400.00', number_format((float) $rows[1]->amount, 2, '.', ''));
    }

    /**
     * The client approvals (20.00 then 30.00): the money leaves once, and
     * the ledger charges for it exactly once.
     */
    public function test_approved_withdrawal_debits_exactly_once(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '100.00', 'w4-approve-credit');

        $first  = WalletHelper::createWithdrawal($user->id, 20.00, $this->withdrawTypeId());
        $second = WalletHelper::createWithdrawal($user->id, 30.00, $this->withdrawTypeId());
        $this->assertLedgerBalances($user->id, '50.00', 'Two holds standing');

        app(UserWithdrawalController::class)->approve($first->id);
        app(UserWithdrawalController::class)->approve($second->id);

        $wallet = UserWallet::where('user_id', $user->id)->first();
        $this->assertSame('50.00', number_format((float) $wallet->cut_amount, 2, '.', ''), 'Both payouts recorded once.');
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''), 'Both holds released.');

        $this->assertLedgerBalances($user->id, '50.00', 'After both withdrawals are paid');
    }

    /** A second settlement of the same request must change nothing at all. */
    public function test_double_approval_is_refused_and_moves_no_money(): void
    {
        $user = $this->makeUser();
        $this->credit($user->id, '100.00', 'w4-double-credit');
        $withdrawal = WalletHelper::createWithdrawal($user->id, 40.00, $this->withdrawTypeId());

        app(UserWithdrawalController::class)->approve($withdrawal->id);
        $afterFirst = $this->available($user->id);
        $rowsAfterFirst = WalletLog::where('user_id', $user->id)->count();

        $response = app(UserWithdrawalController::class)->approve($withdrawal->id);

        $this->assertSame(400, $response->getStatusCode(), 'A second approval must be refused.');
        $this->assertSame($afterFirst, $this->available($user->id), 'and must move no money.');
        $this->assertSame($rowsAfterFirst, WalletLog::where('user_id', $user->id)->count(), 'and must write no row.');
        $this->assertLedgerBalances($user->id, '60.00', 'After a refused double approval');
    }

    /**
     * THE CROSS-USER CASE. A salary hold whose related_id happens to equal a
     * different user's withdrawal id must be left completely alone.
     */
    public function test_settling_a_withdrawal_cannot_touch_another_users_hold(): void
    {
        $victim = $this->makeUser();
        $this->credit($victim->id, '80.00', 'w4-victim-credit');

        // SalaryTransactionController::updateUserSalary shape: a
        // 'withdrawal_pending' row whose related_id is a USER id.
        WalletHelper::reserve($victim->id, 25.00, 'salary_transaction', $victim->id);
        $victimHold = WalletLog::where('user_id', $victim->id)->where('operation', 'withdrawal_pending')->firstOrFail();

        // Another user raises a withdrawal; force its id to collide with the
        // victim's user id, which is exactly what the old unscoped lookup keyed on.
        $other = $this->makeUser();
        $this->credit($other->id, '60.00', 'w4-other-credit');
        $withdrawal = WalletHelper::createWithdrawal($other->id, 15.00, $this->withdrawTypeId());
        DB::table('user_withdrawals')->where('id', $withdrawal->id)->update(['id' => $victim->id]);

        app(UserWithdrawalController::class)->reject($victim->id);

        $victimHold->refresh();
        $this->assertSame('withdrawal_pending', $victimHold->operation, 'The victim hold must not be rewritten.');
        $this->assertSame('-25.00', number_format((float) $victimHold->amount, 2, '.', ''));
        $this->assertSame((int) $victim->id, (int) $victimHold->user_id, 'and must not be moved to another wallet.');

        $this->assertLedgerBalances($victim->id, '55.00', 'The victim wallet is untouched by another user withdrawal');
    }
}
