<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry;
use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\BuildsASwitchCarryWorld;

/**
 * The two interleavings of ONE gift and the settlement of its host, forced with a row lock as a barrier
 * instead of left to timing. Both are the order a real queue produces (the race run did produce them).
 */
class SwitchOrderTest extends AgencyRegressionTestCase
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

    private function world(): array
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        // a gift sent after T: its bucket is booked now, its unit accrual is still on the queue
        $sentAt = time();
        incrementMonthlyDiamond((int) $host->id, 5000, $sentAt, $this->agencyId);
        // the counter row exists (a first gift of the count would have made it)
        DB::table('unit_target_counters')->insertOrIgnore(['user_id' => $host->id, 'epoch' => $changeId, 'counted_diamonds' => 0, 'consumed_diamonds' => 0, 'units_paid' => 0, 'next_sequence' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$host, $changeId, $sentAt];
    }

    /**
     * A: the settlement reads the window, THEN the gift's accrual commits (offset booked), THEN the seed: the gift is
     * paid once.
     */
    public function test_accrual_committing_between_the_settlement_read_and_its_seed(): void
    {
        [$host, $changeId, $sentAt] = $this->world();

        DB::beginTransaction();
        DB::table('unit_target_counters')->where('user_id', $host->id)->lockForUpdate()->first();   // the barrier
        $settler = $this->spawn('settle_worker.php', [(string) ((int) (microtime(true) * 1000000)), (string) ($changeId - 1)]);
        $this->awaitBarrier(1);   // the settler is blocked on the counter (old code: after its window read; fixed code: before it)
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'qa-A-' . uniqid(), $sentAt);
        DB::commit();
        $this->finish([$settler]);

        $this->assertTotals($host, 45000);
    }

    /** B: the gift's accrual checks "already carried?" BEFORE the seed exists, waits on the counter, and counts AFTER the seed. */
    public function test_accrual_checked_before_the_seed_and_counted_after_it(): void
    {
        [$host, $changeId, $sentAt] = $this->world();

        DB::beginTransaction();
        DB::table('unit_target_counters')->where('user_id', $host->id)->lockForUpdate()->first();   // the barrier
        $acc = $this->spawn('accrue_worker.php', [(string) $host->id, (string) $this->agencyId, '5000', (string) $changeId, (string) $sentAt, 'qa-B-' . uniqid()]);
        $this->awaitBarrier(1);   // the worker is blocked on the counter (old code: after it found no seed)
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());   // same connection: the barrier is ours
        DB::commit();
        $this->finish([$acc]);

        $this->assertTotals($host, 45000);
    }

    /** D: the settlement delivered twice: both copies list the host as pending, then queue on claim(); the second must do nothing. */
    public function test_two_deliveries_of_the_settlement_settle_the_host_once(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, 45000);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $qid = (int) $this->queueRow($changeId, $host)->id;

        DB::beginTransaction();
        DB::table('f_targets__switch_hosts')->where('id', $qid)->lockForUpdate()->first();   // the barrier: both copies wait in claim()
        $now = (string) ((int) (microtime(true) * 1000000));
        $a = $this->spawn('settle_worker.php', [$now, (string) ($changeId - 1)]);
        $b = $this->spawn('settle_worker.php', [$now, (string) ($changeId - 1)]);
        $this->awaitBarrier(2);   // both copies are blocked in claim()
        DB::commit();
        $this->finish([$a, $b]);

        $this->assertSame(1, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count(), 'one carry');
        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $host->id)->where('is_finished', 0)->where('period_type', '!=', 'unit')->count(), 'no tiered row reopened by a second settlement');
        $this->assertTotals($host, 45000);
    }

    /**
     * E: claim() takes the queue row's lock BEFORE it reads the row. A delivery that listed the host as pending and reaches claim()
     * while another one holds the row must see the row as that one leaves it (done), not as it listed it: a plain read there
     * judged a done row "pending", wrote it back to pending and settled the host a second time (the claim mutant that survived
     * Order D, where the receipt key hid the second pass).
     */
    public function test_a_delivery_waiting_on_the_row_sees_it_done_and_does_nothing(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, 45000);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        $qid = (int) $this->queueRow($changeId, $host)->id;

        DB::beginTransaction();
        DB::table('f_targets__switch_hosts')->where('id', $qid)->lockForUpdate()->first();   // the barrier: another delivery holds the row
        $late = $this->spawn('settle_worker.php', [(string) ((int) (microtime(true) * 1000000)), (string) ($changeId - 1)]);
        $this->awaitBarrier(1);   // the late delivery listed the host as pending and waits in claim()
        // the delivery holding the row finishes it (its own settlement is not what this test measures)
        DB::table('f_targets__switch_hosts')->where('id', $qid)->update(['state' => 'done', 'attempts' => 1, 'settled_at' => now()]);
        DB::commit();
        $this->finish([$late]);

        $row = DB::table('f_targets__switch_hosts')->where('id', $qid)->first(['state', 'attempts']);
        $this->assertSame('done', $row->state, 'the late delivery wrote the done row back');
        $this->assertSame(1, (int) $row->attempts, 'the late delivery claimed a done row');
        $this->assertSame(0, DB::table('unit_target_accruals')->where('user_id', $host->id)->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->count(), 'the late delivery settled a done host');
    }

    /** C: two saves of "switch to unit" at once (a double submit): both read "tiered" before either commits; a gift between them. */
    public function test_two_concurrent_switches_to_unit_with_a_gift_between(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, 40000);
        DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(10000, '1.0000');
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        DB::table('settings')->insert(['key' => UnitTargetSystem::SETTING_KEY, 'value' => 'tiered']);
        \Illuminate\Support\Facades\Cache::flush();

        DB::beginTransaction();
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->lockForUpdate()->first();   // the barrier
        $second = $this->spawn('switch_worker.php', ['unit']);
        $this->awaitBarrier(1);   // B is blocked on the settings row (old code: after it read "tiered")
        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);   // A
        \Illuminate\Support\Facades\Cache::flush();
        $epoch1 = UnitTargetLedger::currentEpoch();
        incrementMonthlyDiamond((int) $host->id, 5000, time(), $this->agencyId);
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $epoch1, UnitTargetLedger::SOURCE_GIFT, null, 'qa-C1-' . uniqid(), time());
        DB::commit();
        $this->finish([$second]);

        \Illuminate\Support\Facades\Cache::flush();
        $changes = DB::table('unit_target_system_changes')->orderByDesc('id')->limit(2)->get(['id', 'from_system', 'to_system']);
        fwrite(STDERR, 'QA changes ' . json_encode($changes) . " epoch1={$epoch1}\n");
        $epoch2 = UnitTargetLedger::currentEpoch();
        $sentAt = time() + 2;
        incrementMonthlyDiamond((int) $host->id, 5000, $sentAt, $this->agencyId);
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $epoch2, UnitTargetLedger::SOURCE_GIFT, null, 'qa-C2-' . uniqid(), $sentAt);
        foreach ($changes->reverse() as $c) {
            (new SettleTargetSystemSwitch((int) $c->id))->handle($this->ledger());
        }
        foreach ([1, 2, 3, 4] as $pass) {
            (new ReconcileTargetSystemSwitchCarry($epoch2, $pass))->handle($this->ledger());
        }
        $this->assertTotals($host, 50000);
    }

    private function assertTotals($host, int $sent): void
    {
        $c = $this->counterOf($host);
        $q = $this->queueRow((int) DB::table('unit_target_system_changes')->max('id'), $host);
        foreach (DB::table('unit_target_accruals')->where('user_id', $host->id)->orderBy('id')->get(['source_type', 'diamonds', 'created_at']) as $a) {
            fwrite(STDERR, 'QA   accrual ' . json_encode($a) . "\n");
        }
        fwrite(STDERR, "QA sent={$sent} counted={$c->counted_diamonds} units={$c->units_paid} wallet={$this->hostBalance($host)} state={$q->state} carry={$q->carry_diamonds} net_seen={$q->net_seen}\n");
        $this->assertSame('done', $q->state);
        $this->assertSame($sent, (int) $c->counted_diamonds, 'every diamond counted exactly once');
        $this->assertSame(0, bccomp(bcmul('1', (string) intdiv($sent, 10000), 4), $this->hostBalance($host), 4), 'wallet = whole units x $1');
    }

    /**
     * Proceeds once $n other connections of this database wait on a row lock - the barrier. A fixed sleep guessed the
     * workers' boot time: on a loaded machine a worker reached the barrier after the test had already committed, the
     * interleaving never happened and the test passed on the code it was written against.
     */
    private function awaitBarrier(int $n): void
    {
        $waiting = 0;
        $deadline = microtime(true) + 90;
        do {
            $waiting = (int) DB::selectOne(
                "SELECT /*+ MAX_EXECUTION_TIME(5000) */ COUNT(*) AS n FROM information_schema.innodb_trx t"
                . ' JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id'
                . " WHERE t.trx_state = 'LOCK WAIT' AND p.db = DATABASE() AND t.trx_mysql_thread_id <> CONNECTION_ID()"
            )->n;
            if ($waiting >= $n) {
                return;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        $this->fail("the barrier saw {$waiting} of {$n} workers waiting: the interleaving did not happen");
    }

    private function spawn(string $script, array $args): array
    {
        $env = getenv();
        $env['QA_ROOT'] = base_path();
        $env['QA_QUEUE'] = 'sync';
        $env['QA_FAKE_RECONCILE'] = '1';
        $p = proc_open(array_merge([PHP_BINARY, __DIR__ . DIRECTORY_SEPARATOR . $script, DB::getDatabaseName()], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        fclose($pipes[0]);

        return ['proc' => $p, 'pipes' => $pipes, 'script' => $script];
    }

    private function finish(array $procs): void
    {
        foreach ($procs as $e) {
            $so = stream_get_contents($e['pipes'][1]);
            $se = stream_get_contents($e['pipes'][2]);
            $code = proc_close($e['proc']);
            fwrite(STDERR, sprintf("QA %s exit=%d out=%s err=%s\n", $e['script'], $code, trim($so) ?: '-', substr(trim($se), 0, 400) ?: '-'));
            $this->assertStringStartsWith('OK', trim($so), 'the worker must finish');
        }
    }
}
