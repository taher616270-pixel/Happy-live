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
 * Tiered -> unit -> tiered inside one window: the diamonds the unit engine
 * paid for are never scored by the tiered engine again (paid_as_units), the
 * remainder it did not pay for comes back as progress (returned carry) -
 * credited to the switch instant, not to the day the job happens to run -
 * and no wallet ever goes down.
 */
class SwitchCarryRoundTripTest extends AgencyRegressionTestCase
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

    public function test_the_unpaid_remainder_returns_as_progress_and_the_paid_units_are_never_scored_again(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $row = $this->receivedThisMonth($host, 40000);

        // 15,000 per unit: 40,000 -> two units ($2.00), 10,000 left over.
        $this->policy(15000, '1.0000');
        $balances = [$this->hostBalance($host), $this->agencyBalance()];

        $toUnit = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($toUnit))->handle($this->ledger());

        $this->assertSame(0, bccomp(bcadd($balances[0], '2.0000', 4), $this->hostBalance($host), 4), 'two units paid at the switch');
        $counter = $this->counterOf($host);
        $this->assertSame(10000, (int) $counter->counted_diamonds - (int) $counter->consumed_diamonds, 'precondition: 10,000 carried, unpaid');

        // Back to tiered, three days later - T2 is the instant the remainder must be credited to.
        Carbon::setTestNow(Carbon::create(2026, 9, 21, 9, 0, 0, 'UTC'));
        $toTiered = $this->switchTo(UnitTargetSystem::TIERED);
        $queued = $this->queueRow($toTiered, $host);
        $this->assertNotNull($queued, 'a host with an unpaid remainder is on the return queue');
        $this->assertSame(TargetSystemSwitchHost::TO_TIERED, $queued->direction);

        // The job runs late, in the next window of a weekly world - here simply later the same month.
        Carbon::setTestNow(Carbon::create(2026, 9, 23, 9, 0, 0, 'UTC'));
        (new SettleTargetSystemSwitch($toTiered))->handle($this->ledger());

        $queued = $this->queueRow($toTiered, $host);
        $this->assertSame(TargetSystemSwitchHost::DONE, $queued->state);
        $this->assertSame(10000, (int) $queued->carry_diamonds, 'the 10,000 remainder was handed back');
        $this->assertSame('2026-09-21', (string) DB::table('unit_target_returned_carries')->where('user_id', $host->id)->value('credited_date'), 'credited to the switch instant, not the day the job ran');

        $counter = $this->counterOf($host);
        $this->assertSame((int) $counter->consumed_diamonds, (int) $counter->counted_diamonds, 'the counter no longer holds the remainder');

        // A ladder that tells 10,000 from 40,000 apart, live from now: the next
        // tiered sweep sees raw 40,000 - offset 40,000 (every counted diamond
        // is offset, paid or carried) + returned 10,000 = 10,000 -> the 10,000
        // tier ($7.00), never the 40,000 tier ($28.00) the paid units would
        // make if they were scored again.
        $this->ladder([10000, 40000], 70, Carbon::now());
        (new HostEarningsService($host, month: 9, year: 2026))->calculateTarget(9, 2026);

        $open = UserTargetEarning::query()->where('user_id', $host->id)->where('is_finished', 0)->sole();
        $this->assertSame(10000, (int) $open->target_diamonds, 'exactly the unpaid remainder is progress again: the 10,000 tier, not the 40,000 one');
        $this->assertSame(0, bccomp((string) $open->earning_usd, '7.0000', 4), 'the returned remainder reached the 10,000 tier and paid it once');

        // I3: no wallet went down across the round trip; I2: 40,000 = 30,000 paid as units + 10,000 scored by the tier.
        $this->assertSame(0, bccomp(bcadd($balances[0], '9.0000', 4), $this->hostBalance($host), 4), '$2.00 in units + $7.00 for the tier, and not a cent of it twice');
        $this->assertSame(40000, 2 * 15000 + (int) $open->target_diamonds);
    }

    public function test_a_switch_back_before_any_unit_completed_returns_everything(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 6500);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $toUnit = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($toUnit))->handle($this->ledger());
        $this->assertSame(0, bccomp($before, $this->hostBalance($host), 4), '6,500 under a 10,000 unit pays nothing yet');

        Carbon::setTestNow(Carbon::now()->addHours(2));
        $toTiered = $this->switchTo(UnitTargetSystem::TIERED);
        (new SettleTargetSystemSwitch($toTiered))->handle($this->ledger());

        $this->ladder([6500, 13000], 70, Carbon::now());
        (new HostEarningsService($host, month: 9, year: 2026))->calculateTarget(9, 2026);
        $open = UserTargetEarning::query()->where('user_id', $host->id)->where('is_finished', 0)->sole();
        $this->assertSame(6500, (int) $open->target_diamonds, 'the whole 6,500 is tiered progress again, counted once (the 6,500 tier, not 13,000)');
        $this->assertSame(0, bccomp(bcadd($before, '4.5500', 4), $this->hostBalance($host), 4), 'paid once by the tier: 6,500 / 1000 x 70% = $4.55');
    }
}
