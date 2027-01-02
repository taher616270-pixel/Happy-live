<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * A 100,000-diamond tier, a host at 40,000 when the system flips to units priced 10,000 = $1.00: the host is paid
 * $4.00 the moment the switch settles, nothing of the 40,000 is lost, and nothing is paid twice.
 */
class SwitchCarryOwnerExampleTest extends AgencyRegressionTestCase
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

    public function test_forty_thousand_under_a_hundred_thousand_tier_pays_four_dollars_at_the_switch(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 40000);
        $this->assertSame('0.0000', bcadd((string) $row->earning_usd, '0', 4), 'precondition: no tier reached, nothing paid by the tiered engine');

        $policy = $this->policy(10000, '1.0000');
        $hostBefore = $this->hostBalance($host);
        $agencyBefore = $this->agencyBalance();

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $queued = $this->queueRow($changeId, $host);
        $this->assertNotNull($queued, 'the switch wrote the host on its queue at T');
        $this->assertSame(TargetSystemSwitchHost::PENDING, $queued->state);
        $this->assertSame((int) $policy->id, (int) $queued->policy_id, 'the price is frozen on the queue row at T');

        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $row->refresh();
        $this->assertSame(1, (int) $row->is_finished);
        $this->assertSame(UserTargetEarning::CLOSED_BY_SYSTEM_SWITCH, $row->closed_by);
        $this->assertSame('0.0000', bcadd((string) $row->earning_usd, '0', 4), 'the closed tiered row still says nothing: the units are paid on the unit row');

        $this->assertSame(0, bccomp(bcadd($hostBefore, '4.0000', 4), $this->hostBalance($host), 4), 'the host got exactly $4.00: 40,000 / 10,000 x $1.00');
        $this->assertSame(0, bccomp(bcadd($agencyBefore, '0.4000', 4), $this->agencyBalance(), 4), 'the agency got 10% of the host\'s $4.00, once');

        $counter = $this->counterOf($host);
        $this->assertSame(40000, (int) $counter->counted_diamonds);
        $this->assertSame(40000, (int) $counter->consumed_diamonds, 'remainder 0: all four units completed');
        $this->assertSame(4, (int) $counter->units_paid);
        $this->assertSame($changeId, (int) $counter->epoch);

        $queued = $this->queueRow($changeId, $host);
        $this->assertSame(TargetSystemSwitchHost::DONE, $queued->state);
        $this->assertSame(40000, (int) $queued->carry_diamonds);
        $this->assertSame(40000, (int) $queued->net_seen);
        $this->assertSame((int) $row->id, (int) $queued->earning_row_id);

        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count(), 'one accrual for the carry');
        $this->assertSame(40000, (int) DB::table('unit_target_diamond_offsets')->where('user_id', $host->id)->sum('diamonds'), 'the carried diamonds are offset so the tiered engine can never score them again');

        // I2: diamonds sent = paid as units + remainder.
        $this->assertSame(40000, (int) $counter->units_paid * 10000 + ((int) $counter->counted_diamonds - (int) $counter->consumed_diamonds));
    }

    public function test_a_tier_already_paid_is_not_carried_only_what_lies_above_it(): void
    {
        $this->ladder(100000, 70);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 140000);
        $tierPaid = bcadd((string) $row->earning_usd, '0', 4);
        $this->assertSame(0, bccomp($tierPaid, '70.0000', 4), 'precondition: the 100,000 tier paid $70.00 (100,000 / 1000 x 70%) under the tiered rules');

        $this->policy(10000, '1.0000');
        $hostBefore = $this->hostBalance($host);
        $this->assertSame(0, bccomp($hostBefore, '70.0000', 4), 'precondition: the tier reached the wallet before T');

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $row->refresh();
        $this->assertSame(0, bccomp((string) $row->earning_usd, $tierPaid, 4), 'the tiered row is closed at what it had paid, never restated');
        $this->assertSame(40000, (int) $this->queueRow($changeId, $host)->carry_diamonds, 'only the 40,000 above the achieved tier carry');
        $this->assertSame(0, bccomp(bcadd($hostBefore, '4.0000', 4), $this->hostBalance($host), 4), '$70.00 from the tier + $4.00 from the carry, the 100,000 never paid twice');

        // Running the settlement again moves nothing: the host is done, the key is claimed.
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());
        $this->assertSame(0, bccomp(bcadd($hostBefore, '4.0000', 4), $this->hostBalance($host), 4), 'a second run pays nothing more');
        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->count());
    }

    public function test_a_user_with_no_agency_is_neither_queued_nor_carried(): void
    {
        $this->ladder(100000);
        $this->policy();
        $outsider = $this->host(['agency_id' => 0, 'type_user' => 0, 'exchange_diamonds' => 777]);

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $this->assertNull($this->queueRow($changeId, $outsider));
        $this->assertNull($this->counterOf($outsider));
        $this->assertSame(777, (int) DB::table('users')->where('id', $outsider->id)->value('exchange_diamonds'), 'user diamonds are not the target\'s to touch');
    }
}
