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
 * (a client's suspicion): two hosts'
 * user_target row showed a level-19 tier closed at $299.54 at 09:36, the
 * switch to units ran at 10:25 the SAME day (49 minutes later, inside the
 * SAME still-open window - not a stale closed one like
 * SettleTargetSystemSwitchAnchorTest's August scenario), and their
 * user_target_earnings row for that window closed with earning_usd=0.0000,
 * closed_by=system_switch.
 *
 * This reproduces the shape the title names: the tier ladder changes
 * (effective immediately, "the owner's immediate-effect rule" -
 * TargetGeneration::startNew()) BETWEEN the moment a host's diamonds
 * actually reached a tier and the moment the switch settles their STILL-OPEN
 * window. SettleTargetSystemSwitchAnchorTest already proved the anchor stops
 * a ladder edit made AFTER a window CLOSED from repricing it - this proves
 * (or refutes) the narrower case that anchor does not cover: an edit landing
 * INSIDE the window's own still-open lifetime, before the switch, when the
 * row being settled is the CURRENT one and Target::currentLadder($anchor)
 * necessarily reads whatever generation was in force at the anchor (switch)
 * instant - which is the NEW ladder, not the one the host actually earned
 * the tier under a few minutes earlier.
 *
 * floorUnlessDiamondsFell()/neverBelowWhatWasAlreadyPaid() are the
 * protection this is checking: raw diamonds have NOT fallen (the host still
 * has every diamond that earned the tier), so the floor should hold
 * `earning_usd` at whatever the row already carries regardless of what the
 * ladder says now - the same guarantee that protects a closed window from a
 * later edit, extended to a still-open one being closed by the switch
 * itself.
 */
class SettleTargetSystemSwitchTierRemovedTest extends AgencyRegressionTestCase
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

    public function test_a_tier_removed_between_achievement_and_the_switch_does_not_claw_back_the_paid_amount(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 21, 9, 0, 0, 'UTC'));

        UsersJoinedAgency::create([
            'agency_id' => $this->agencyId,
            'user_id' => $this->host->id,
            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);

        // Level 19's tier: 500,000 diamonds, 70% share.
        TargetGeneration::startNew([$this->row(500000, 70)], Carbon::create(2026, 1, 1));

        MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $this->host->id, 'agency_id' => $this->agencyId,
            'month' => 9, 'year' => 2026,
        ], ['monthly_diamond_received' => 500000]);

        // 09:36 - the host's diamonds reach the tier; a real tiered pass
        // prices the (still open) window.
        Carbon::setTestNow(Carbon::create(2026, 9, 21, 9, 36, 0, 'UTC'));
        (new HostEarningsService($this->host, month: 9, year: 2026))->calculateTarget(9, 2026);

        $row = UserTargetEarning::query()->where('user_id', $this->host->id)
            ->where('month', 9)->where('year', 2026)->sole();
        $this->assertSame(0, (int) $row->is_finished, 'precondition: the window is still open');
        $paidAmount = (string) $row->earning_usd;
        $this->assertNotSame('0.0000', $paidAmount, 'precondition: the tier was actually paid something');

        // Between 09:36 and 10:25, the ladder for the NEW unit system is set
        // up and takes effect immediately - the tier the host just earned no
        // longer exists on the live generation.
        Carbon::setTestNow(Carbon::create(2026, 9, 21, 10, 0, 0, 'UTC'));
        TargetGeneration::startNew([$this->row(5000000, 70)], Carbon::now());

        // 10:25 - the switch to units, and its settlement.
        Carbon::setTestNow(Carbon::create(2026, 9, 21, 10, 25, 0, 'UTC'));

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
        $this->assertSame(
            0,
            bccomp((string) $row->earning_usd, $paidAmount, 4),
            "the tier the host already earned at 09:36 ({$paidAmount}) must not be clawed back to "
            . "{$row->earning_usd} just because the ladder changed before the 10:25 settle pass ran - "
            . 'the raw diamonds behind it never fell.'
        );
    }
}
