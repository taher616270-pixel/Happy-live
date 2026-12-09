<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\Feature\Regression\EarningsActionRaceTest;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #603 follow-up: the AGENCY branch of EarningsAction (the user branch is in EarningsActionRaceTest) was not covered by
 * a race. Two admins press "pay" / "give back" for the same agency in the same instant: the agency wallet row is
 * locked and the amount judged against the locked row, so exactly one of two requests for the whole balance (or the
 * whole paid-out amount) may succeed, and the wallet, the monthly rows and the payout log must still agree. Real
 * committed rows and two real PHP processes released together (TwoProcessRace), so no DatabaseTransactions.
 */
class EarningsActionAgencyRaceTest extends TestCase
{
    private ?int $agencyId = null;
    private ?int $adminId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['agencies', 'agency_wallets', 'agency_target_earnings', 'earning_payout_transactions', 'admin_users'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
        $this->adminId = DB::table('admin_users')->insertGetId([
            'email' => 'race603a_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'race', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // type 1 is the only agency type with an earnings wallet the panel can pay out of
        $this->agencyId = DB::table('agencies')->insertGetId(['name' => 'QA-603a-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->agencyId) {
            DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $this->agencyId)->delete();
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }
        if ($this->adminId) {
            DB::table('admin_users')->where('id', $this->adminId)->delete();
        }
        parent::tearDown();
    }

    /** @return list<string> what each worker printed */
    private function raceTwo(string $direction, string $amount): array
    {
        $args = [$this->agencyId, $direction, $amount, '{barrier}', $this->adminId];
        $r = TwoProcessRace::run(dirname(__DIR__, 2) . '/Support/earnings_race_agency_worker.php', $args, $args, 1, ['ready' => true])[0];

        return [$r['a']['out'], $r['b']['out']];
    }

    private function wallet(array $attrs): void
    {
        DB::table('agency_wallets')->updateOrInsert(['agency_id' => $this->agencyId], $attrs + ['pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function log(): int
    {
        return DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $this->agencyId)->count();
    }

    public function test_two_simultaneous_agency_payouts_of_the_whole_balance_pay_exactly_once(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $this->wallet(['balance' => 100, 'cut_amount' => 0]);
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $this->agencyId)->delete();

            $outs = $this->raceTwo('decrement', '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'success')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertSame(1, $this->log(), 'one log row');
            $this->assertEquals(100, DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('cut_amount'), 'paid once, not twice');
            $this->assertEquals(100, DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->sum('cut_amount'), 'rows agree with the wallet');
        }
    }

    public function test_two_simultaneous_agency_give_backs_succeed_once_and_the_ledgers_still_agree(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $this->wallet(['balance' => 500, 'cut_amount' => 100]);
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('earning_payout_transactions')->where('type', 1)->where('oid', $this->agencyId)->delete();
            DB::table('agency_target_earnings')->insert(['agency_id' => $this->agencyId, 'earning_usd' => 0, 'cut_amount' => 100, 'month' => 1, 'year' => 2026, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()]);

            $outs = $this->raceTwo('increment', '100');

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'success')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(0, DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('cut_amount'), 'given back once');
            $this->assertEquals(0, DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->sum('cut_amount'), 'rows agree, none negative');
            $this->assertSame(1, $this->log());
        }
    }
}
