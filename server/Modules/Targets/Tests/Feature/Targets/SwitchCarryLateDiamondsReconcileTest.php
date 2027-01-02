<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * A gift sent before the switch whose monthly booking (IncreaseDiamondJob)
 * lands AFTER the settlement computed the carry: neither engine counted it.
 * The reconciliation pass carries it - once - and a gift received after the
 * switch (counted by the unit engine) is never mistaken for it.
 */
class SwitchCarryLateDiamondsReconcileTest extends AgencyRegressionTestCase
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

    public function test_diamonds_booked_after_the_settlement_are_carried_once_when_two_passes_agree(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $switchInstant = Carbon::now()->copy();
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());
        Bus::assertDispatched(ReconcileTargetSystemSwitchCarry::class);
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4));

        // The late booking: a 15,000 gift sent two minutes BEFORE T, whose queued month-bucket job runs only now.
        Carbon::setTestNow($switchInstant->copy()->addMinutes(4));
        incrementMonthlyDiamond((int) $host->id, 15000, $switchInstant->copy()->subMinutes(2)->getTimestamp(), $this->agencyId);

        // A gift AFTER T, counted by the unit engine as any post-switch gift is: in the bucket AND offset.
        incrementMonthlyDiamond((int) $host->id, 10000, Carbon::now()->getTimestamp(), $this->agencyId);
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 10000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'gift-after-' . uniqid(), Carbon::now()->getTimestamp());
        $this->assertSame(0, bccomp(bcadd($before, '5.0000', 4), $this->hostBalance($host), 4), 'precondition: the post-switch gift paid its own unit');

        // Pass 1 sees the 15,000 but waits for a second reading.
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        (new ReconcileTargetSystemSwitchCarry($changeId, 1))->handle($this->ledger());
        $this->assertSame(0, bccomp(bcadd($before, '5.0000', 4), $this->hostBalance($host), 4), 'one reading is not enough: a gift in flight looks the same');
        $this->assertSame(40000, (int) $this->queueRow($changeId, $host)->carry_diamonds);

        // Pass 2 agrees: the 15,000 is carried - one unit paid, 5,000 left in the counter. The post-switch 10,000 is NOT carried.
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        (new ReconcileTargetSystemSwitchCarry($changeId, 2))->handle($this->ledger());
        $this->assertSame(0, bccomp(bcadd($before, '6.0000', 4), $this->hostBalance($host), 4), 'the late 15,000 paid one more unit');
        $queued = $this->queueRow($changeId, $host);
        $this->assertSame(55000, (int) $queued->carry_diamonds);
        $this->assertSame(55000, (int) $queued->net_seen);
        $counter = $this->counterOf($host);
        $this->assertSame(5000, (int) $counter->counted_diamonds - (int) $counter->consumed_diamonds);
        $this->assertSame(2, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count());

        // The late gift's own accrual, redelivered or retried AFTER the reconciliation carried its diamonds: dropped, not counted twice.
        Carbon::setTestNow(Carbon::now()->addMinute());
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 15000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'late-retry-' . uniqid(), $switchInstant->copy()->subMinutes(2)->getTimestamp());
        $this->assertSame(0, bccomp(bcadd($before, '6.0000', 4), $this->hostBalance($host), 4), 'a retried accrual for a gift the carry already counted pays nothing');
        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_GIFT)->count(), 'only the post-switch gift accrued as a gift');

        // Pass 3 and a replay of pass 2 find nothing new.
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        (new ReconcileTargetSystemSwitchCarry($changeId, 3))->handle($this->ledger());
        (new ReconcileTargetSystemSwitchCarry($changeId, 2))->handle($this->ledger());
        $this->assertSame(0, bccomp(bcadd($before, '6.0000', 4), $this->hostBalance($host), 4));
        $this->assertSame(2, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count());

        // I2 across everything: 40,000 + 15,000 + 10,000 = 6 units x 10,000 + 5,000 remainder.
        $this->assertSame(65000, (int) $counter->units_paid * 10000 + ((int) $counter->counted_diamonds - (int) $counter->consumed_diamonds));
    }
}
