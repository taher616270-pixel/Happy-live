<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * One host failing must cost nobody else their settlement, must be visible
 * (queue row `failed` + the unsettled-hosts review list, not a log line),
 * and a retry must pay him once - never the others again.
 */
class SwitchCarryFailureAndIdempotencyTest extends AgencyRegressionTestCase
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

    public function test_a_failing_host_is_named_and_retried_once_while_the_others_are_paid_once(): void
    {
        $this->ladder(100000);
        $alice = $this->host();
        $bob = $this->host();
        $this->receivedThisMonth($alice, 40000);
        $this->receivedThisMonth($bob, 20000);
        $this->policy(10000, '1.0000');
        $aliceBefore = $this->hostBalance($alice);
        $bobBefore = $this->hostBalance($bob);

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);

        $bobId = (int) $bob->id;
        $broken = new class($bobId) extends UnitTargetLedger {
            public function __construct(private int $victim) {}

            public function seedCarry(int $userId, int $agencyId, int $diamonds, int $epoch, string $accrualKey, ?UnitTargetPolicy $policy, ?int $occurredAt = null): int
            {
                if ($userId === $this->victim) {
                    throw new \RuntimeException('injected: the counter could not be written');
                }

                return parent::seedCarry($userId, $agencyId, $diamonds, $epoch, $accrualKey, $policy, $occurredAt);
            }
        };

        (new SettleTargetSystemSwitch($changeId))->handle($broken);

        $this->assertSame(0, bccomp(bcadd($aliceBefore, '4.0000', 4), $this->hostBalance($alice), 4), 'alice settled despite bob');
        $this->assertSame(0, bccomp($bobBefore, $this->hostBalance($bob), 4), 'bob was paid nothing by a failed attempt');

        $bobRow = $this->queueRow($changeId, $bob);
        $this->assertSame(TargetSystemSwitchHost::FAILED, $bobRow->state);
        $this->assertSame(1, (int) $bobRow->attempts);
        $this->assertStringContainsString('injected', (string) $bobRow->last_error);
        $this->assertSame(0, (int) DB::table('user_target_earnings')->where('user_id', $bob->id)->value('is_finished'), 'bob\'s window stays OPEN: the money may still be owed');
        $this->assertSame(1, DB::table('target_earning_unsettled_hosts')->where('user_id', $bob->id)->whereNull('settled_at')->count(), 'bob is on the review list the sweep uses');
        Bus::assertDispatched(SettleTargetSystemSwitch::class, fn ($job) => true);

        // The retry: a healthy ledger. Bob is paid; alice is not paid again.
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $this->assertSame(0, bccomp(bcadd($bobBefore, '2.0000', 4), $this->hostBalance($bob), 4), 'bob paid his two units on the retry');
        $this->assertSame(0, bccomp(bcadd($aliceBefore, '4.0000', 4), $this->hostBalance($alice), 4), 'alice still exactly $4.00');
        $this->assertSame(TargetSystemSwitchHost::DONE, $this->queueRow($changeId, $bob)->state);
        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $alice->id)->count());
        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $bob->id)->count());

        // And a third run is a no-op.
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());
        $this->assertSame(0, bccomp(bcadd($aliceBefore, '4.0000', 4), $this->hostBalance($alice), 4));
        $this->assertSame(0, bccomp(bcadd($bobBefore, '2.0000', 4), $this->hostBalance($bob), 4));
    }

    public function test_the_same_carry_key_seeded_twice_counts_once(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 1000);
        $policy = $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $before = $this->hostBalance($host);

        $key = SettleTargetSystemSwitch::carryKey($changeId, (int) $host->id, 40000);
        $first = DB::transaction(fn () => $this->ledger()->seedCarry((int) $host->id, $this->agencyId, 40000, $changeId, $key, $policy));
        $second = DB::transaction(fn () => $this->ledger()->seedCarry((int) $host->id, $this->agencyId, 40000, $changeId, $key, $policy));

        $this->assertSame(40000, $first);
        $this->assertSame(0, $second, 'a replay of the same key counts nothing');
        $this->assertSame(40000, (int) $this->counterOf($host)->counted_diamonds);
        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4), 'paid once');
        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->count());
    }

    public function test_the_price_is_the_policy_in_force_at_the_switch_not_one_written_after_it(): void
    {
        $this->ladder(100000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        $this->policy(10000, '1.0000');
        $before = $this->hostBalance($host);

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);

        // An admin re-prices units between the switch and the (queued) settlement.
        Carbon::setTestNow(Carbon::now()->addMinutes(3));
        $this->policy(10000, '100.0000');

        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $this->assertSame(0, bccomp(bcadd($before, '4.0000', 4), $this->hostBalance($host), 4), 'priced at $1.00 per unit, the policy frozen at T - not $100.00');
    }
}
