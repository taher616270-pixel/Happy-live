<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * The carry of a switch between the two systems, one test for each case.
 */
class SwitchCarryReviewFixesTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheWorld();
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
    }

    protected function tearDown(): void
    {
        $this->cleanUpTheWorld();
        parent::tearDown();
    }

    private function settle(int $changeId): void
    {
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());
    }

    /** A3: unit -> tiered -> unit with no tiered sweep in between: the returned remainder is not stranded. */
    public function test_a_returned_carry_nobody_scored_yet_is_carried_into_the_next_unit_count(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $toUnit = $this->switchTo(UnitTargetSystem::UNIT);
        $this->settle($toUnit);

        // A 5,000 gift under the unit system: counted, carried (no unit completes).
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        incrementMonthlyDiamond((int) $host->id, 5000, Carbon::now()->getTimestamp(), $this->agencyId);
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $toUnit, UnitTargetLedger::SOURCE_GIFT, null, 'a3-' . uniqid(), Carbon::now()->getTimestamp());

        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $toTiered = $this->switchTo(UnitTargetSystem::TIERED);
        $this->settle($toTiered);
        $this->assertSame(5000, (int) DB::table('unit_target_returned_carries')->where('user_id', $host->id)->sum('diamonds'), 'precondition: the 5,000 went back to the window');
        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $host->id)->where('is_finished', 0)->count(), 'precondition: no sweep reopened the row');

        // Straight back to unit, before any tiered sweep.
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $backToUnit = $this->switchTo(UnitTargetSystem::UNIT);
        $this->assertNotNull($this->queueRow($backToUnit, $host), 'the host is queued although he has no open row: his returned carry is unscored');
        $this->settle($backToUnit);

        $counter = DB::table('unit_target_counters')->where('user_id', $host->id)->where('epoch', $backToUnit)->first();
        $this->assertNotNull($counter);
        $this->assertSame(5000, (int) $counter->counted_diamonds - (int) $counter->consumed_diamonds, 'the 5,000 is live unit progress again');
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4), 'and nothing was paid twice: $4.00 for the original 40,000 only');
    }

    /** F6: without the BD add-on, no BD commission is booked on a unit - not on the row, not for anybody else. */
    public function test_without_the_bd_addon_a_unit_books_no_bd_commission(): void
    {
        if (FeatureCalls::has('bd.installed')) {
            $this->markTestSkipped('the BD add-on answers bd.installed in this environment; its absence cannot be simulated');
        }

        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $this->settle($changeId);

        $row = DB::table('user_target_earnings')->where('user_id', $host->id)->where('period_type', 'unit')->first();
        $this->assertNotNull($row);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '4.0000', 4));
        $this->assertSame(0, bccomp((string) $row->agency_earning_usd, '0.4000', 4));
        $this->assertSame(0, bccomp((string) $row->bd_commission_usd, '0', 4), 'no BD add-on: the BD share is 0, not 5% of the host amount');
        $this->assertSame(0, bccomp((string) DB::table('unit_target_payouts')->where('user_id', $host->id)->sum('bd_unit_amount'), '0', 4));
    }

    /** A tier replaced after it was paid is not carried - only what lies above it. */
    public function test_a_tier_replaced_after_it_was_paid_is_not_carried_again(): void
    {
        $this->ladder(100000, 70);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 140000);
        $this->assertSame(0, bccomp((string) $row->earning_usd, '70.0000', 4));
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        // The 100,000 tier is replaced by a 200,000 one before the switch: the final pass sees no achieved tier.
        TargetGeneration::startNew([[
            'diamonds' => 200000, 'usd' => 70, 'hours' => 0, 'days' => 0, 'agency_share' => 10, 'app_profit_percentage' => 20, 'db_percentage' => 5,
        ]], Carbon::now()->copy()->subMinute());

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $this->settle($changeId);

        $row->refresh();
        $this->assertSame(0, bccomp((string) $row->earning_usd, '70.0000', 4), 'the paid tier is not clawed back');
        $this->assertSame(40000, (int) $this->queueRow($changeId, $host)->carry_diamonds, 'only the 40,000 above the tier that WAS paid carry - never the 100,000 the tier consumed');
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4));
    }

    /** A switch recorded before the queue existed, overtaken by a newer one, is refused without inventing a queue for it. */
    public function test_an_old_switch_without_a_queue_overtaken_by_a_newer_one_is_refused_and_queues_nothing(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 40000);
        $policy = $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        // T1 as a pre-deploy install would have left it: the change row alone, no queue.
        $t1 = (int) DB::table('unit_target_system_changes')->insertGetId([
            'from_system' => UnitTargetSystem::TIERED, 'from_period' => 'monthly', 'to_system' => UnitTargetSystem::UNIT,
            'policy_id' => $policy->id, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
        DB::table('settings')->updateOrInsert(['key' => UnitTargetSystem::SETTING_KEY], ['value' => UnitTargetSystem::UNIT]);
        \Illuminate\Support\Facades\Cache::flush();

        // T2 overtakes it.
        Carbon::setTestNow(Carbon::now()->addMinutes(3));
        $t2 = $this->switchTo(UnitTargetSystem::TIERED);
        $this->assertGreaterThan($t1, $t2);

        $this->settle($t1);

        $this->assertSame(0, DB::table('f_targets__switch_hosts')->where('change_id', $t1)->count(), 'the stale switch got no queue of its own');
        $row->refresh();
        $this->assertSame(0, (int) $row->is_finished, 'the window stays open for the live system');
        $this->assertNull($this->counterOf($host));
        $this->assertSame(0, bccomp($before, $this->hostBalance($host), 4));
    }
}
