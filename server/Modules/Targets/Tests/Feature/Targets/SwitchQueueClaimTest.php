<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Entities\TargetSystemSwitchHost;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\TargetSystemSwitchQueue;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * The settlement's queue row decides whether a host is settled again. A mutant that made
 * TargetSystemSwitchHost::isWorkable() answer true survived four test files: nothing asked the queue what it does with a row that
 * is done, superseded, or failed with its attempts used up - the settlement's own listing never offers those rows, so only a
 * second delivery that reaches claim() with a row it listed before (Order D) or a direct claim can tell.
 */
class SwitchQueueClaimTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheWorld();
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->cleanUpTheWorld();
        parent::tearDown();
    }

    /** @return array{0:int,1:\App\Models\User,2:int} [changeId, host, queue row id] */
    private function queued(int $diamonds = 45000): array
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, $diamonds);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);

        return [$changeId, $host, (int) $this->queueRow($changeId, $host)->id];
    }

    private function setRow(int $id, string $state, int $attempts): void
    {
        DB::table('f_targets__switch_hosts')->where('id', $id)->update(['state' => $state, 'attempts' => $attempts]);
    }

    private function claimed(int $id): ?TargetSystemSwitchHost
    {
        return DB::transaction(fn () => TargetSystemSwitchQueue::claim($id));
    }

    public function test_a_row_the_queue_still_owes_is_claimed_and_counted(): void
    {
        [, , $id] = $this->queued();

        $row = $this->claimed($id);

        $this->assertNotNull($row);
        $this->assertSame(1, (int) DB::table('f_targets__switch_hosts')->where('id', $id)->value('attempts'));
    }

    /** @return array<string, array{0:string,1:int}> */
    public static function finishedRows(): array
    {
        return [
            'done' => [TargetSystemSwitchHost::DONE, 1],
            'superseded' => [TargetSystemSwitchHost::SUPERSEDED, 0],
            'failed, attempts used up' => [TargetSystemSwitchHost::FAILED, TargetSystemSwitchHost::MAX_ATTEMPTS],
        ];
    }

    /** @dataProvider finishedRows */
    public function test_a_finished_row_is_not_claimed_and_not_touched(string $state, int $attempts): void
    {
        [, , $id] = $this->queued();
        $this->setRow($id, $state, $attempts);

        $this->assertNull($this->claimed($id), "a {$state} row was claimed again");
        $row = DB::table('f_targets__switch_hosts')->where('id', $id)->first(['state', 'attempts']);
        $this->assertSame($state, $row->state);
        $this->assertSame($attempts, (int) $row->attempts);
    }

    public function test_a_failed_row_with_attempts_left_is_claimed_back_to_pending(): void
    {
        [, , $id] = $this->queued();
        $this->setRow($id, TargetSystemSwitchHost::FAILED, TargetSystemSwitchHost::MAX_ATTEMPTS - 1);

        $this->assertNotNull($this->claimed($id), 'a failed row with an attempt left was not retried');
        $row = DB::table('f_targets__switch_hosts')->where('id', $id)->first(['state', 'attempts']);
        $this->assertSame(TargetSystemSwitchHost::PENDING, $row->state);
        $this->assertSame(TargetSystemSwitchHost::MAX_ATTEMPTS, (int) $row->attempts);
    }

    /** the money: a host already settled and paid is not carried a second time when the settlement is delivered again */
    public function test_a_second_settlement_of_a_done_host_carries_nothing_again(): void
    {
        [$changeId, $host, $id] = $this->queued(45000);

        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());
        $this->assertSame(TargetSystemSwitchHost::DONE, DB::table('f_targets__switch_hosts')->where('id', $id)->value('state'));
        $paid = $this->hostBalance($host);
        $counted = (int) $this->counterOf($host)->counted_diamonds;

        $this->assertNull($this->claimed($id), 'a done row was claimed again');
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count(), 'one carry');
        $this->assertSame($counted, (int) $this->counterOf($host)->counted_diamonds);
        $this->assertSame(0, bccomp($paid, $this->hostBalance($host), 4), 'the host was paid twice');
    }
}
