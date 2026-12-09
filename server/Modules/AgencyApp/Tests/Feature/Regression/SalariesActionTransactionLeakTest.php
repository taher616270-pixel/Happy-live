<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Actions\EarningsAction;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#385: identical shape to #382
 * (PayEarningsAction) - EarningsAction::handle() opened a transaction
 * manually (DB::beginTransaction()) and refused a low-balance "decrement"
 * request with a plain `return` - never DB::commit(), never DB::rollBack().
 * The connection was left sitting inside an open transaction.
 *
 * This app runs laravel/octane (see composer.json), where a worker's DB
 * connection is reused across many unrelated requests - see
 * PaySalariesTransactionLeakTest's docblock for the full mechanism. No
 * DatabaseTransactions here, deliberately: that trait wraps the whole test
 * in its own outer transaction, which would mask exactly the
 * transaction-depth bug under test.
 */
class SalariesActionTransactionLeakTest extends TestCase
{
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users_wallets', 'wallet_logs', 'user_target_earnings', 'earning_payout_transactions'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($this->userIds) {
            DB::table('earning_payout_transactions')->whereIn('oid', $this->userIds)->delete();
            DB::table('user_target_earnings')->whereIn('user_id', $this->userIds)->delete();
            DB::table('wallet_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users_wallets')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }

        parent::tearDown();
    }

    private function hostWithNoBalance(): User
    {
        $host = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $host->id;

        return $host;
    }

    private function hostWithBalance(float $balance): User
    {
        $host = $this->hostWithNoBalance();
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $host->id],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        return $host;
    }

    private function decrementUser(User $host, ?float $amount): void
    {
        request()->merge([
            'id'          => $host->id,
            'type'        => 'user',
            'amount'      => $amount,
            'select_type' => 'decrement',
        ]);

        (new EarningsAction())->handle(request());
    }

    public function test_a_refused_low_balance_decrement_does_not_leave_the_connection_inside_an_open_transaction(): void
    {
        $host = $this->hostWithNoBalance(); // salary == 0, any positive amount is refused

        $before = DB::transactionLevel();
        $this->assertSame(0, $before, 'precondition: no transaction open before this test acts');

        $this->decrementUser($host, 50);

        $this->assertSame(
            $before,
            DB::transactionLevel(),
            'a refused decrement must not leave the connection inside an open transaction - '
            . 'dangerous under Octane\'s persistent workers, where the next unrelated '
            . 'request on this worker would inherit it (voice-room/meow-live-backend#385).'
        );
    }

    public function test_a_second_legitimate_payment_after_a_refused_one_is_not_silently_erased_by_a_later_unrelated_rollback(): void
    {
        // Request 1 (refused): the defect under test leaves the connection
        // inside an open transaction.
        $refused = $this->hostWithNoBalance();
        $this->decrementUser($refused, 50);

        // Request 2 (legitimate, on the same "worker"/connection - the
        // Octane scenario): pays in full.
        $paid = $this->hostWithBalance(100.00);
        $this->decrementUser($paid, null); // null amount = pay the whole balance

        $this->assertSame(
            100,
            (int) UserTargetEarning::where('user_id', $paid->id)->value('cut_amount'),
            'precondition: the second payment appears to have gone through'
        );
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $paid->id)->count());

        // Simulate the worker later hitting any unrelated failure elsewhere
        // that calls DB::rollBack() once - a normal, harmless thing to do IF
        // the connection is not already sitting inside a leaked transaction.
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $this->assertSame(
            100,
            (int) UserTargetEarning::where('user_id', $paid->id)->value('cut_amount'),
            'voice-room/meow-live-backend#385: the second payment reported "success" to its '
            . 'caller and must stay durably committed - a later, unrelated rollback on this '
            . 'connection must never be able to reach it. If this is 0, the refused first '
            . 'payment left the connection inside an open transaction that swallowed it.'
        );
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $paid->id)->count());
    }

    /**
     * voice-room/meow-live-backend#380, reshaped by #603. This used to force a TOCTOU gap: handle() judged the
     * balance on plain reads and ledgerAdjustPaid() re-read it under the lock a moment later, so a payout landing
     * in between made the locked re-read throw NotInfMoneyException, whose own message the admin had to see.
     * #603 closed the gap at the root: the wallet row is locked FIRST and the amount is judged against the locked
     * row, so there is no stale gate left to race.
     *
     * The same race is still forced (a real write on a genuinely separate connection, fired from a DB::listen()
     * hook the instant the first plain read of the wallet runs, i.e. before the lock) and the guarantee is now
     * stronger: "pay the whole balance" pays what the LOCKED row holds (10), not what a stale read said (100),
     * and the three ledgers record that same figure.
     */
    public function test_a_balance_that_changes_before_the_lock_is_judged_on_the_locked_row(): void
    {
        $host = $this->hostWithBalance(100.00);

        config(['database.connections.race' => config('database.connections.mysql')]);

        $raced = false;
        DB::listen(function ($query) use (&$raced, $host) {
            if ($raced) {
                return;
            }
            $sql = strtolower($query->sql);
            if (
                str_contains($sql, 'users_wallets')
                && str_contains($sql, 'select')
                && !str_contains($sql, 'for update')
                && in_array($host->id, $query->bindings, true)
            ) {
                $raced = true;
                DB::connection('race')->table('users_wallets')
                    ->where('user_id', $host->id)
                    ->update(['balance' => 10]);
            }
        });

        request()->merge([
            'id' => $host->id, 'type' => 'user', 'amount' => null, 'select_type' => 'decrement',
        ]);
        $response = (new EarningsAction())->handle(request());

        DB::purge('race');

        $this->assertTrue($raced, 'the race trap never fired - the query shape this test keys on changed');
        $this->assertSame('success', $response->getPlugin()->getOptions()['toastr']['type']);

        $this->assertEquals(10, DB::table('users_wallets')->where('user_id', $host->id)->value('cut_amount'), 'the wallet paid out a stale figure');
        $this->assertEqualsWithDelta(-10.0, (float) EarningPayoutTransaction::where('oid', $host->id)->value('amount'), 0.0001, 'the payout log did not record what moved');
        $this->assertEquals(10, UserTargetEarning::where('user_id', $host->id)->sum('cut_amount'), 'the monthly row disagrees with the wallet');
    }
}
