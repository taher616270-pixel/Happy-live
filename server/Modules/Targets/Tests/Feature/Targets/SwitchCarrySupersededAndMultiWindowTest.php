<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * Two switches in quick succession, and a host with more than one open
 * tiered window: no diamond is settled twice and none is lost.
 */
class SwitchCarrySupersededAndMultiWindowTest extends AgencyRegressionTestCase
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

    public function test_a_switch_overtaken_before_its_job_ran_is_superseded_and_the_window_stays_open(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $t1 = $this->switchTo(UnitTargetSystem::UNIT);
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        $t2 = $this->switchTo(UnitTargetSystem::TIERED);

        $this->assertSame(TargetSystemSwitchHost::SUPERSEDED, $this->queueRow($t1, $host)->state, 'T2 took over T1\'s unworked host');

        // The late T1 job: refuses, and does not close or carry anything.
        (new SettleTargetSystemSwitch($t1))->handle($this->ledger());
        $row->refresh();
        $this->assertSame(0, (int) $row->is_finished, 'the tiered window is still open under the tiered system');
        $this->assertNull($this->counterOf($host), 'no unit counter was ever opened for the host');
        $this->assertSame(0, bccomp($before, $this->hostBalance($host), 4));

        // T2's own job: nothing to return (no counter), nothing to close.
        (new SettleTargetSystemSwitch($t2))->handle($this->ledger());
        $this->assertNull($this->queueRow($t2, $host), 'no unit remainder, so nothing was queued for the way back');

        // The next tiered sweep still sees all 40,000.
        (new HostEarningsService($host, month: 9, year: 2026))->calculateTarget(9, 2026);
        $open = UserTargetEarning::query()->where('user_id', $host->id)->where('is_finished', 0)->sole();
        $this->assertSame(40000, (int) $open->achieved_diamond);
    }

    public function test_a_host_with_a_monthly_and_a_weekly_window_open_carries_once(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $monthly = $this->receivedThisMonth($host, 40000);

        // An older weekly row of the same month left open: the
        // same monthly diamonds would be carried twice if both rows carried.
        $weeklyId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $host->id, 'user_agency_id' => $this->agencyId,
            'month' => 9, 'year' => 2026, 'period_type' => 'weekly',
            'period_start' => '2026-09-07', 'period_end' => '2026-09-13',
            'earning_usd' => 0, 'agency_earning_usd' => 0, 'achieved_diamond' => 40000, 'is_finished' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $this->assertSame(1, (int) DB::table('user_target_earnings')->where('id', $weeklyId)->value('is_finished'), 'the weekly row is closed');
        $monthly->refresh();
        $this->assertSame(1, (int) $monthly->is_finished);
        $this->assertSame((int) $monthly->id, (int) $this->queueRow($changeId, $host)->earning_row_id, 'the carry came from the monthly row - the period in force at T');
        $this->assertSame(40000, (int) $this->counterOf($host)->counted_diamonds, 'carried once, not 80,000');
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4));
    }
}
