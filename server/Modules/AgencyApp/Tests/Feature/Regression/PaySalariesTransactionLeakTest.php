<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Actions\PayEarningsAction;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#382: PayEarningsAction::handle() opens a
 * transaction manually (DB::beginTransaction()) and refuses a low-balance
 * request with a plain `return` — never `DB::commit()`, never
 * `DB::rollBack()`. The connection is left sitting inside an open
 * transaction.
 *
 * Under Octane (this app runs laravel/octane, see composer.json) a worker's
 * DB connection is reused across many unrelated requests. The next request
 * this same worker serves calling DB::beginTransaction() does not open a
 * real transaction - it sees one already open and only pushes a SAVEPOINT
 * (Laravel's nested-transaction emulation). Its own DB::commit() therefore
 * only releases that savepoint; the real, still-open outer transaction from
 * the FIRST (refused) request is never closed. A later, completely
 * unrelated failure anywhere else on that worker that triggers
 * DB::rollBack() then erases everything sitting inside that leaked outer
 * transaction - including a SECOND salary payment that already returned
 * "success" to its own caller.
 *
 * No DatabaseTransactions here, deliberately: that trait wraps the whole
 * test in its own outer transaction, which would mask exactly the
 * transaction-depth bug under test.
 */
class PaySalariesTransactionLeakTest extends TestCase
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

        // Failsafe: start every test from a clean transaction depth, in case
        // a previous test in the same process leaked one.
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

    private function payUser(User $host, ?float $amount): void
    {
        request()->merge([
            'id'     => $host->id,
            'type'   => 'user',
            'amount' => $amount,
        ]);

        (new PayEarningsAction())->handle(request());
    }

    public function test_a_refused_low_balance_payment_does_not_leave_the_connection_inside_an_open_transaction(): void
    {
        $host = $this->hostWithNoBalance(); // salary == 0, any positive amount is refused

        $before = DB::transactionLevel();
        $this->assertSame(0, $before, 'precondition: no transaction open before this test acts');

        $this->payUser($host, 50);

        $this->assertSame(
            $before,
            DB::transactionLevel(),
            'a refused payment must not leave the connection inside an open transaction - '
            . 'dangerous under Octane\'s persistent workers, where the next unrelated '
            . 'request on this worker would inherit it (voice-room/meow-live-backend#382).'
        );
    }

    public function test_a_second_legitimate_payment_after_a_refused_one_is_not_silently_erased_by_a_later_unrelated_rollback(): void
    {
        // Request 1 (refused): the defect under test leaves the connection
        // inside an open transaction.
        $refused = $this->hostWithNoBalance();
        $this->payUser($refused, 50);

        // Request 2 (legitimate, on the same "worker"/connection - the
        // Octane scenario): pays in full.
        $paid = $this->hostWithBalance(100.00);
        $this->payUser($paid, null); // null amount = pay the whole balance

        $this->assertSame(
            100,
            (int) UserTargetEarning::where('user_id', $paid->id)->value('cut_amount'),
            'precondition: the second payment appears to have gone through'
        );
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $paid->id)->count());

        // Simulate the worker later hitting any unrelated failure elsewhere
        // that calls DB::rollBack() once - a normal, harmless thing to do
        // IF the connection is not already sitting inside a leaked
        // transaction. If request 1 left one open, this rollback (which
        // belongs to neither request) reaches all the way down and erases
        // the second, already-"successful" payment with it.
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $this->assertSame(
            100,
            (int) UserTargetEarning::where('user_id', $paid->id)->value('cut_amount'),
            'voice-room/meow-live-backend#382: the second payment reported "success" to its '
            . 'caller and must stay durably committed - a later, unrelated rollback on this '
            . 'connection must never be able to reach it. If this is 0, the refused first '
            . 'payment left the connection inside an open transaction that swallowed it.'
        );
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $paid->id)->count());
    }
}
