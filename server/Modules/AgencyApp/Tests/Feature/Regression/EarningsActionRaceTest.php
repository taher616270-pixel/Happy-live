<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #603: two admins press "pay" / "give back" for the same user in the same instant. The wallet row is locked and
 * the amount judged against the LOCKED row, so exactly one of two requests for the whole balance (or the whole
 * paid-out amount) may succeed and the wallet and the monthly rows must still agree. Real committed rows and two
 * real PHP processes released together by a barrier file, so no DatabaseTransactions here (it would put both
 * on one connection and hide the race).
 */
class EarningsActionRaceTest extends TestCase
{
    private array $userIds = [];
    private ?int $adminId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['users_wallets', 'user_target_earnings', 'earning_payout_transactions', 'admin_users'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
        $this->adminId = DB::table('admin_users')->insertGetId([
            'email' => 'race603_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'race', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('earning_payout_transactions')->where('type', 0)->whereIn('oid', $this->userIds)->delete();
            DB::table('user_target_earnings')->whereIn('user_id', $this->userIds)->delete();
            // the real EarningsAction writes a wallet_logs row per success, committed in the worker processes
            DB::table('wallet_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users_wallets')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        if ($this->adminId) {
            DB::table('admin_users')->where('id', $this->adminId)->delete();
        }
        parent::tearDown();
    }

    /** @return list<string> what each worker printed */
    private function raceTwo(int $userId, string $direction, string $amount): array
    {
        $args = [$userId, $direction, $amount, '{barrier}', $this->adminId];
        $r = TwoProcessRace::run(dirname(__DIR__, 2) . '/Support/earnings_race_worker.php', $args, $args, 1, ['ready' => true])[0];

        return [$r['a']['out'], $r['b']['out']];
    }

    private function newUser(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $u->id;

        return $u;
    }

    public function test_two_simultaneous_payouts_of_the_whole_balance_pay_exactly_once(): void
    {
        $u = $this->newUser();
        DB::table('users_wallets')->insert(['user_id' => $u->id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        for ($round = 0; $round < 3; $round++) {
            DB::table('users_wallets')->where('user_id', $u->id)->update(['balance' => 100, 'cut_amount' => 0]);
            DB::table('user_target_earnings')->where('user_id', $u->id)->delete();
            DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $u->id)->delete();

            $outs = $this->raceTwo($u->id, 'decrement', '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'success')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertSame(1, DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $u->id)->count(), 'one log row');
            $this->assertEquals(100, DB::table('users_wallets')->where('user_id', $u->id)->value('cut_amount'), 'paid once, not twice');
            $this->assertEquals(100, DB::table('user_target_earnings')->where('user_id', $u->id)->sum('cut_amount'), 'rows agree with the wallet');
        }
    }

    public function test_two_simultaneous_give_backs_of_everything_paid_succeed_once_and_the_ledgers_still_agree(): void
    {
        $u = $this->newUser();
        DB::table('users_wallets')->insert(['user_id' => $u->id, 'balance' => 500, 'cut_amount' => 100, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        for ($round = 0; $round < 3; $round++) {
            DB::table('users_wallets')->where('user_id', $u->id)->update(['balance' => 500, 'cut_amount' => 100]);
            DB::table('user_target_earnings')->where('user_id', $u->id)->delete();
            DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $u->id)->delete();
            DB::table('user_target_earnings')->insert(['user_id' => $u->id, 'hours' => '0 / 0', 'days' => '0 / 0', 'earning_usd' => 0, 'agency_earning_usd' => 0, 'cut_amount' => 100, 'month' => 1, 'year' => 2026, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()]);

            $outs = $this->raceTwo($u->id, 'increment', '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'success')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(0, DB::table('users_wallets')->where('user_id', $u->id)->value('cut_amount'), 'given back once');
            $this->assertEquals(0, DB::table('user_target_earnings')->where('user_id', $u->id)->sum('cut_amount'), 'rows agree, none negative');
            $this->assertSame(1, DB::table('earning_payout_transactions')->where('type', 0)->where('oid', $u->id)->count());
        }
    }
}
