<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Actions\PayEarningsAction;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#380 follow-up: PayEarningsAction.php had two
 * exception-message leaks, deferred behind #382 (a dangling-transaction bug
 * in the same file, now merged as #382/#385). Landed as its own commit on
 * top of that merge, per sleem's instruction, to avoid conflicting with
 * mqld's fix.
 *
 *  1. User::findOrFail()/Agency::findOrFail() leaked a ModelNotFoundException
 *     whose default message names the Eloquent model class.
 *  2. The outer catch(\Exception) forwarded anything except the one class
 *     (NotInfMoneyException) actually meant to be user-facing - including
 *     AgencyWalletHelper's internal "must be a host agency (type=1)"
 *     wallet-type invariant message.
 *
 * Both fixes are placed BEFORE any DB::transaction() opens (or, for the
 * catch, only take effect after mqld's DB::transaction() closures have
 * already committed/rolled back on their own) - no dangling-transaction risk
 * reintroduced.
 */
class Issue380PaySalariesActionExceptionLeakTest extends TestCase
{
    private array $userIds = [];
    private array $agencyIds = [];

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->agencyIds) {
            DB::table('earning_payout_transactions')->whereIn('oid', $this->agencyIds)->where('type', 1)->delete();
            DB::table('agency_target_earnings')->whereIn('agency_id', $this->agencyIds)->delete();
            DB::table('agency_wallet_logs')->whereIn('agency_id', $this->agencyIds)->delete();
            DB::table('agency_wallets')->whereIn('agency_id', $this->agencyIds)->delete();
            DB::table('agencies')->whereIn('id', $this->agencyIds)->delete();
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

    public function test_paying_a_nonexistent_user_reports_a_clean_message_not_a_model_not_found_leak(): void
    {
        $request = Request::create('/admin/_handle_action_', 'POST', [
            'id' => 999999999, 'type' => 'user', 'amount' => 10,
        ]);
        app()->instance('request', $request);
        request()->merge(['id' => 999999999, 'amount' => 10]);

        $response = (new PayEarningsAction())->handle($request)->send();
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('No query results for model', $body['toastr']['content']);
        $this->assertStringNotContainsString('App\\Models\\User', $body['toastr']['content']);
        $this->assertSame(__('user not found'), $body['toastr']['content']);
    }

    public function test_paying_a_nonexistent_agency_reports_a_clean_message_not_a_model_not_found_leak(): void
    {
        $request = Request::create('/admin/_handle_action_', 'POST', [
            'id' => 999999999, 'type' => 'agency', 'amount' => 10,
        ]);
        app()->instance('request', $request);
        request()->merge(['id' => 999999999, 'amount' => 10]);

        $response = (new PayEarningsAction())->handle($request)->send();
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('No query results for model', $body['toastr']['content']);
        $this->assertStringNotContainsString('Modules\\AgencyApp\\Entities\\Agency', $body['toastr']['content']);
        $this->assertSame(__('This agency not found'), $body['toastr']['content']);
    }

    private function hostWithBalance(float $balance): User
    {
        $host = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $host->id;
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $host->id],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        return $host;
    }

    private function pay(User $host, $amount)
    {
        request()->merge(['id' => $host->id, 'type' => 'user', 'amount' => $amount]);

        return (new PayEarningsAction())->handle(request());
    }

    /**
     * #604: the gate judges the wallet row it has just LOCKED. A balance that drops
     * (from another connection) before the lock is taken is therefore refused by the
     * gate itself - "Low balance" - and nothing is written. The drop is forced from a
     * genuinely separate PDO connection inside a DB::listen() hook on the first plain
     * (unlocked) users_wallets read for this user.
     */
    public function test_a_balance_that_drops_before_the_lock_is_refused_by_the_locked_gate_with_low_balance(): void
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

        $response = $this->pay($host, 50);
        DB::purge('race');

        $this->assertTrue($raced, 'the race trap never fired - the query shape this test keys on changed');
        $this->assertSame(0, EarningPayoutTransaction::where('oid', $host->id)->count(), 'a payout the raced balance could not cover must not be recorded');
        $this->assertSame(0, DB::transactionLevel());

        $toastr = $response->getPlugin()->getOptions()['toastr'];
        $this->assertSame('error', $toastr['type']);
        $this->assertSame('Low balance', (string) $toastr['content']);
    }

    /**
     * #604: the wallet row is really locked (FOR UPDATE, inside the transaction) while
     * the amount is judged. Proven from a separate connection: the moment the locked read
     * has run, a write to that row from another connection must be blocked.
     */
    public function test_the_wallet_row_is_held_locked_inside_the_transaction_while_the_amount_is_judged(): void
    {
        $host = $this->hostWithBalance(100.00);

        config(['database.connections.race' => config('database.connections.mysql')]);

        $lockedReadSeen = false;
        $insideTransaction = false;
        $otherConnectionBlocked = false;
        DB::listen(function ($query) use (&$lockedReadSeen, &$insideTransaction, &$otherConnectionBlocked, $host) {
            if ($lockedReadSeen) {
                return;
            }
            $sql = strtolower($query->sql);
            if (
                str_contains($sql, 'users_wallets')
                && str_contains($sql, 'select')
                && str_contains($sql, 'for update')
                && in_array($host->id, $query->bindings, true)
            ) {
                $lockedReadSeen = true;
                $insideTransaction = DB::transactionLevel() > 0;
                $race = DB::connection('race');
                $race->statement('SET SESSION innodb_lock_wait_timeout = 1');
                try {
                    $race->table('users_wallets')->where('user_id', $host->id)->update(['balance' => 10]);
                } catch (QueryException $e) {
                    $otherConnectionBlocked = true;
                }
            }
        });

        $order = [];
        DB::listen(function ($query) use (&$order, $host) {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'users_wallets') && str_contains($sql, 'for update') && in_array($host->id, $query->bindings, true)) {
                $order[] = 'lock';
            } elseif (str_contains($sql, 'user_target_earnings') && (str_starts_with($sql, 'insert') || str_starts_with($sql, 'update'))) {
                $order[] = 'write';
            }
        });

        $response = $this->pay($host, 50);
        DB::purge('race');

        $this->assertTrue($lockedReadSeen, 'no FOR UPDATE read of the wallet row happened - the gate is judging an unlocked row');
        $this->assertSame('lock', $order[0] ?? null, 'the wallet row must be locked BEFORE the payout is judged and anything is written (#604); order seen: ' . implode(',', $order));
        $this->assertTrue($insideTransaction, 'the locked read must run inside the payout transaction');
        $this->assertTrue($otherConnectionBlocked, 'another connection could write the wallet row while the gate judged it - the row is not held locked');
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $host->id)->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    /**
     * The deliberate-safe catch (NotInfMoneyException) is still alive as defense in
     * depth: when the wallet changes AFTER the gate has judged it but before
     * ledgerAdjustPaid() re-reads it locked (here: a write on the lock holder's own
     * connection right after the locked read), the wallet layer refuses with its own
     * message, which must reach the admin - not the generic fallback - and nothing is kept.
     */
    public function test_a_balance_that_drops_after_the_gate_forwards_notinfmoneyexceptions_own_message(): void
    {
        $host = $this->hostWithBalance(100.00);

        $dropped = false;
        DB::listen(function ($query) use (&$dropped, $host) {
            if ($dropped) {
                return;
            }
            $sql = strtolower($query->sql);
            if (
                str_contains($sql, 'users_wallets')
                && str_contains($sql, 'select')
                && str_contains($sql, 'for update')
                && in_array($host->id, $query->bindings, true)
            ) {
                $dropped = true;
                DB::table('users_wallets')->where('user_id', $host->id)->update(['balance' => 10]);
            }
        });

        $response = $this->pay($host, 50);

        $this->assertTrue($dropped, 'the trap never fired - the locked-read query shape changed');
        $this->assertSame(0, EarningPayoutTransaction::where('oid', $host->id)->count(), 'a payout the wallet refused must not be recorded');
        $this->assertSame(0, (int) UserTargetEarning::where('user_id', $host->id)->value('cut_amount'), 'the half-done payout must roll back');
        $this->assertSame(0, DB::transactionLevel());

        $toastr = $response->getPlugin()->getOptions()['toastr'];
        $this->assertSame('error', $toastr['type']);
        $this->assertSame('Insufficient balance.', (string) $toastr['content']);
    }

    private function hostAgencyWithBalance(float $balance): int
    {
        $owner = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $owner->id;
        $agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-380ag-' . uniqid(), 'type' => 1, 'status' => 1, 'app_owner_id' => $owner->id, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->agencyIds[] = $agencyId;
        DB::table('agency_wallets')->updateOrInsert(
            ['agency_id' => $agencyId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        return $agencyId;
    }

    private function payAgency(int $agencyId, $amount)
    {
        request()->merge(['id' => $agencyId, 'type' => 'agency', 'amount' => $amount]);

        return (new PayEarningsAction())->handle(request());
    }

    private function agencyWalletRead(string $sql, array $bindings, int $agencyId, bool $locked): bool
    {
        $sql = strtolower($sql);

        return str_contains($sql, 'agency_wallets')
            && str_starts_with($sql, 'select')
            && str_contains($sql, 'for update') === $locked
            && in_array($agencyId, $bindings, true);
    }

    /** #604, agency branch: the agency wallet row is locked (FOR UPDATE, inside the transaction) before anything is written. */
    public function test_the_agency_wallet_row_is_held_locked_inside_the_transaction_while_the_amount_is_judged(): void
    {
        $agencyId = $this->hostAgencyWithBalance(100.00);

        config(['database.connections.race' => config('database.connections.mysql')]);

        $lockedReadSeen = false;
        $insideTransaction = false;
        $otherConnectionBlocked = false;
        DB::listen(function ($query) use (&$lockedReadSeen, &$insideTransaction, &$otherConnectionBlocked, $agencyId) {
            if ($lockedReadSeen || ! $this->agencyWalletRead($query->sql, $query->bindings, $agencyId, true)) {
                return;
            }
            $lockedReadSeen = true;
            $insideTransaction = DB::transactionLevel() > 0;
            $race = DB::connection('race');
            $race->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $race->table('agency_wallets')->where('agency_id', $agencyId)->update(['balance' => 10]);
            } catch (QueryException $e) {
                $otherConnectionBlocked = true;
            }
        });

        $order = [];
        DB::listen(function ($query) use (&$order, $agencyId) {
            $sql = strtolower($query->sql);
            if ($this->agencyWalletRead($query->sql, $query->bindings, $agencyId, true)) {
                $order[] = 'lock';
            } elseif (str_contains($sql, 'agency_target_earnings') && (str_starts_with($sql, 'insert') || str_starts_with($sql, 'update'))) {
                $order[] = 'write';
            }
        });

        $this->payAgency($agencyId, 50);
        DB::purge('race');

        $this->assertTrue($lockedReadSeen, 'no FOR UPDATE read of the agency wallet row happened');
        $this->assertSame('lock', $order[0] ?? null, 'the agency wallet must be locked BEFORE the payout is judged and anything is written (#604); order seen: ' . implode(',', $order));
        $this->assertTrue($insideTransaction, 'the locked read must run inside the payout transaction');
        $this->assertTrue($otherConnectionBlocked, 'another connection could write the agency wallet row while the gate judged it - the row is not held locked');
        $this->assertSame(1, EarningPayoutTransaction::where('oid', $agencyId)->where('type', 1)->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    /** The NotInfMoneyException catch, agency branch: the wallet layer's own refusal reaches the admin and nothing is kept. */
    public function test_an_agency_balance_that_drops_after_the_gate_forwards_notinfmoneyexceptions_own_message(): void
    {
        $agencyId = $this->hostAgencyWithBalance(100.00);

        $dropped = false;
        DB::listen(function ($query) use (&$dropped, $agencyId) {
            if ($dropped || ! $this->agencyWalletRead($query->sql, $query->bindings, $agencyId, true)) {
                return;
            }
            $dropped = true;
            DB::table('agency_wallets')->where('agency_id', $agencyId)->update(['balance' => 10]);
        });

        $response = $this->payAgency($agencyId, 50);

        $this->assertTrue($dropped, 'the trap never fired - the locked-read query shape changed');
        $this->assertSame(0, EarningPayoutTransaction::where('oid', $agencyId)->where('type', 1)->count(), 'a payout the wallet refused must not be recorded');
        $this->assertSame(0, (int) DB::table('agency_target_earnings')->where('agency_id', $agencyId)->sum('cut_amount'), 'the half-done payout must roll back');
        $this->assertSame(0, DB::transactionLevel());

        $toastr = $response->getPlugin()->getOptions()['toastr'];
        $this->assertSame('error', $toastr['type']);
        $this->assertSame('Insufficient balance.', (string) $toastr['content']);
    }

    /** #764: agency twin of the user "Low balance" test - the locked agency gate itself refuses a balance that dropped before the lock. */
    public function test_an_agency_balance_that_drops_before_the_lock_is_refused_by_the_locked_gate_with_low_balance(): void
    {
        $agencyId = $this->hostAgencyWithBalance(100.00);

        config(['database.connections.race' => config('database.connections.mysql')]);

        $raced = false;
        DB::listen(function ($query) use (&$raced, $agencyId) {
            if ($raced || ! $this->agencyWalletRead($query->sql, $query->bindings, $agencyId, false)) {
                return;
            }
            $raced = true;
            DB::connection('race')->table('agency_wallets')->where('agency_id', $agencyId)->update(['balance' => 10]);
        });

        $response = $this->payAgency($agencyId, 50);
        DB::purge('race');

        $this->assertTrue($raced, 'the race trap never fired - the query shape this test keys on changed');
        $this->assertSame(0, EarningPayoutTransaction::where('oid', $agencyId)->where('type', 1)->count(), 'a payout the raced balance could not cover must not be recorded');
        $this->assertSame(0, (int) DB::table('agency_target_earnings')->where('agency_id', $agencyId)->sum('cut_amount'));
        $this->assertSame(0, DB::transactionLevel());

        $toastr = $response->getPlugin()->getOptions()['toastr'];
        $this->assertSame('error', $toastr['type']);
        $this->assertSame('Low balance', (string) $toastr['content']);
    }

    /**
     * Anything that is not the safe class must stay generic: a real
     * QueryException (earning_payout_transactions briefly renamed away) names the table and SQL.
     */
    public function test_an_internal_failure_is_answered_with_the_generic_message_and_logged(): void
    {
        $host = $this->hostWithBalance(100.00);

        Log::spy();

        DB::statement('RENAME TABLE earning_payout_transactions TO salary_trxs_tmp_380pay');
        try {
            $response = $this->pay($host, 50);
        } finally {
            DB::statement('RENAME TABLE salary_trxs_tmp_380pay TO earning_payout_transactions');
        }

        $toastr = $response->getPlugin()->getOptions()['toastr'];
        $this->assertSame('error', $toastr['type']);
        $this->assertSame(__('api_responses.something_went_wrong'), (string) $toastr['content']);
        $this->assertStringNotContainsString('earning_payout_transactions', (string) $toastr['content']);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, (int) UserTargetEarning::where('user_id', $host->id)->value('cut_amount'), 'the half-done payout must roll back');

        Log::shouldHaveReceived('error')
            ->withArgs(fn ($msg, $ctx = []) => $msg === 'PayEarningsAction: payout failed'
                && ($ctx['class'] ?? null) === QueryException::class)
            ->once();
    }

    /**
     * #382 regression guard on the not-found path: refused before any write, so
     * no transaction is left open.
     */
    public function test_not_found_returns_leave_no_transaction_open(): void
    {
        $before = DB::transactionLevel();
        $ghost = new User();
        $ghost->id = 999999999;
        $this->pay($ghost, 10);
        $this->assertSame($before, DB::transactionLevel());
    }
}
