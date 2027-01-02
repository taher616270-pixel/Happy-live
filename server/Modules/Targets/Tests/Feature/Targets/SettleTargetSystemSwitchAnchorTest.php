<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Helpers\Common;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Modules\Targets\Tests\Concerns\PurgesUnitTargetPolicyTables;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * NOT a DatabaseTransactions-cleaned suite in practice, despite the base
 * class: PurgesTargetsTable's DROP/CREATE TRIGGER calls implicitly COMMIT in
 * MySQL, which ends the wrapping transaction this test started inside -
 * measured directly: a first run of this test
 * left `agency_target_system` = 'unit' and a real unit_target_system_changes
 * row committed, and a second run then had UnitTargetSystem::isUnit() true
 * before it ever called switchTo() itself, so HostEarningsService::
 * calculateTarget()'s own unit-system gate silently skipped writing the
 * August UserTargetEarning row this test's own precondition asserts exists.
 * tearDown() below undoes everything this test writes outside the
 * targets/target_generations tables PurgesTargetsTable already owns.
 */

/**
 * SettleTargetSystemSwitch::settleTieredWindows() prices a window that closed possibly months ago: it uses the
 * ladder that was live when the window closed, never the ladder of today.
 */
class SettleTargetSystemSwitchAnchorTest extends AgencyRegressionTestCase
{
    use PurgesTargetsTable;
    use PurgesUnitTargetPolicyTables;

    private int $agencyId;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'unit_target_policies', 'unit_target_system_changes', 'user_target_earnings', 'monthly_diamond_receives'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        $this->purgeTargetsTable();
        Cache::forever('host_agency', 1);

        foreach ([
            'diamonds' => '100', 'hours' => '0', 'days' => '0',
            \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '1000', 'zones_coins' => '1000',
        ] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }

        $this->agencyId = $this->insertAgency(['status' => 1]);
        $this->host = $this->makeUser(['agency_id' => $this->agencyId, 'type_user' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        // agency_target_system first, unconditionally: unit_target_policies is
        // insert-only by trigger, so purgeUnitTargetPolicyTables() below can
        // throw (a fresh test DB with rows this test did not create) and PHP
        // does not run anything after a line that throws - measured directly:
        // this used to come after that call,
        // so a throw there left `agency_target_system` = 'unit' committed for
        // every test that ran afterward, in this suite or any other.
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();

        DB::table('user_target_earnings')->where('user_id', $this->host->id)->delete();
        // The settlement now carries the window's unachieved diamonds into a unit counter: its rows go too.
        foreach (['unit_target_accruals', 'unit_target_payouts', 'unit_target_counters', 'unit_target_diamond_offsets', 'unit_target_returned_carries', 'wallet_logs', 'users_wallets'] as $table) {
            DB::table($table)->where('user_id', $this->host->id)->delete();
        }
        DB::table('f_targets__switch_hosts')->where('user_id', $this->host->id)->delete();
        DB::table('monthly_diamond_receives')->where('user_id', $this->host->id)->delete();
        DB::table('users_joined_agencies')->where('user_id', $this->host->id)->delete();
        $this->purgeUnitTargetPolicyTables();

        // Both generations this test wrote are real, committed rows (the same
        // broken-transaction reason as above) - every other suite in this
        // directory that shares one process assumes `targets`/
        // `target_generations` start empty.
        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function row(int $diamonds, int $usdPercent): array
    {
        return [
            'diamonds' => $diamonds, 'usd' => $usdPercent, 'hours' => 0, 'days' => 0,
            'agency_share' => 7, 'app_profit_percentage' => 20, 'db_percentage' => 3,
        ];
    }

    public function test_the_settle_pass_prices_a_closed_window_by_the_ladder_that_was_live_when_it_closed(): void
    {
        // August: the window that will be settled at the switch boundary.
        Carbon::setTestNow(Carbon::create(2026, 8, 15, 12, 0, 0, 'UTC'));

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        TargetGeneration::startNew([$this->row(100000, 70)], Carbon::create(2026, 1, 1));

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyId,
            'month' => 8, 'year' => 2026,
        ], ['monthly_diamond_received' => 120000]);

        // A real tiered pass in August opens and prices the window's row.
        (new HostEarningsService($this->host, month: 8, year: 2026))->calculateTarget(8, 2026);

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)
            ->where('month', 8)->where('year', 2026)->sole();
        $this->assertSame(0, (int) $row->is_finished, 'precondition: the August window is open');
        $this->assertSame(0, bccomp((string) $row->earning_usd, '70.00', 2),
            'precondition: priced by the 70%-tier ladder live in August');

        // September: the clock the switch and the settle pass actually run at.
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

        // A drifted ladder, live only from September - the August window
        // closed under the OLD one and must never be repriced by this.
        TargetGeneration::startNew([$this->row(100000, 99)], Carbon::now());

        $policy = new UnitTargetPolicy([
            'unit_diamonds' => 1000, 'unit_amount' => '10.0000',
            'agency_percent' => '10.00', 'bd_percent' => '5.00',
            'effective_from' => Carbon::now(),
        ]);
        $policy->validatedAt = Carbon::now();
        $policy->save();

        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);
        $changeId = (int) DB::table('unit_target_system_changes')->max('id');

        (new SettleTargetSystemSwitch($changeId))->handle(app(UnitTargetLedger::class));

        $row->refresh();
        $this->assertSame(1, (int) $row->is_finished, 'the window is closed at the boundary');
        $this->assertSame(0, bccomp((string) $row->earning_usd, '70.00', 2),
            'the settle pass must price the closed August window by the ladder in force when it closed (70%), '
            . 'not the one live today (99%) - repricing it is exactly what a missing anchor caused');
    }
}
