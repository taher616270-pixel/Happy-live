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
 * Gifts landing WHILE the system is switched tiered -> unit lose nothing and
 * count nothing twice (a
 * switch loses nobody's diamonds).
 *
 * WHY REAL PROCESSES. The claim is about a gift's two steps (the bucket write,
 * then the system read that decides whether a unit accrual is dispatched)
 * falling on either side of the switch's transaction and of the settlement's
 * read of the window. One PHP process cannot interleave with itself, so six OS
 * processes (proc_open; pcntl_fork does not exist on Windows) each send one
 * gift at an instant the parent chose, while the parent flips the system and
 * runs the settlement and the reconciliation passes.
 *
 * THE ARITHMETIC. Two hosts, each with 40,000 diamonds already in the month's
 * bucket (tiered window open, no tier reached) and three 7,000 gifts racing the
 * switch: 61,000 per host = 6 units of 10,000 + 1,000 left in the counter,
 * whichever side of the switch each gift fell on. A gift counted twice shows as
 * 68,000; a gift lost as 54,000.
 *
 * NO ROLLBACK HERE: the fixtures are committed, or the workers cannot see them;
 * cleanUpTheWorld() deletes them.
 */
class SwitchCarryConcurrentGiftsTest extends AgencyRegressionTestCase
{
    use BuildsASwitchCarryWorld;

    private const WORKERS = 6;

    private const GIFT = 7000;

    private const INITIAL = 40000;

    private const UNIT = 10000;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row locks are the thing under test; needs MySQL/MariaDB.');
        }

        $this->buildTheWorld();
        Bus::fake([ReconcileTargetSystemSwitchCarry::class, SettleTargetSystemSwitch::class]);
    }

    protected function tearDown(): void
    {
        $this->cleanUpTheWorld();
        parent::tearDown();
    }

    public function test_gifts_racing_the_switch_are_counted_exactly_once(): void
    {
        $this->ladder(100000000);
        $hosts = [$this->host(), $this->host()];

        foreach ($hosts as $host) {
            $this->receivedThisMonth($host, self::INITIAL);
            // The wallet row exists before the race: first-wallet creation (users_wallets and
            // agency_wallets, UNIQUE under firstOrCreate) is a different race,
            // and a worker dying on it says nothing about diamonds.
            DB::table('users_wallets')->insertOrIgnore(['user_id' => $host->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('agency_wallets')->insertOrIgnore(['agency_id' => $this->agencyId, 'created_at' => now(), 'updated_at' => now()]);
        $this->policy(self::UNIT, '1.0000');

        // The switch instant is T; worker i releases its gift at T + (i - 1) s
        // (-1, 0, 1 ... 4 s; the switch itself takes about a second), so the first is always booked under the tiered
        // system and the rest race the switch and its settlement (a run where every gift saw unit raced
        // nothing: a random spread in [-0.5 s, 5.5 s] still drew 0 tiered on a loaded machine).
        // 20 s lead: six worker processes boot in well over 6 s on a loaded machine, and a gift released after its boot is always "after"
        $switchAt = (int) ((microtime(true) + (int) (getenv('SWITCH_GIFTS_LEAD') ?: 20)) * 1000000);
        $processes = $this->startWorkers($hosts, $switchAt);

        while ((int) (microtime(true) * 1000000) < $switchAt) {
            usleep(200);
        }

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $results = $this->collect($processes);

        $confirmed = [];
        foreach ($results as $result) {
            if (preg_match('/^OK (\{.*\})$/m', $result['stdout'], $m) === 1) {
                $confirmed[] = json_decode($m[1], true);
            }
        }
        $this->assertCount(self::WORKERS, $confirmed, 'every gift must be booked; a crashed worker proves nothing: ' . json_encode($results));

        // The queue's late passes: nothing is in flight any more, so two
        // agreeing readings seed whatever the bucket holds that no engine counted.
        foreach ([1, 2, 3] as $pass) {
            (new ReconcileTargetSystemSwitchCarry($changeId, $pass))->handle($this->ledger());
        }

        $sawUnit = count(array_filter($confirmed, fn ($c) => $c['saw_unit']));
        fwrite(STDERR, sprintf("switch-gifts: %d of %d gifts saw the unit system, %d saw tiered\n", $sawUnit, self::WORKERS, self::WORKERS - $sawUnit));
        $this->assertGreaterThan(0, $sawUnit, 'the race needs gifts on the unit side');
        $this->assertLessThan(self::WORKERS, $sawUnit, 'the race needs gifts on the tiered side');

        foreach ($hosts as $host) {
            $gifts = 0;
            foreach ($confirmed as $c) {
                if ($c['user_id'] === (int) $host->id) {
                    $gifts += $c['diamonds'];
                }
            }
            $total = self::INITIAL + $gifts;
            $counter = $this->counterOf($host);
            $this->assertNotNull($counter, 'the host has a counter');

            $accrued = (int) DB::table('unit_target_accruals')->where('user_id', $host->id)->sum('diamonds');
            $this->assertSame($total, $accrued, 'carried + counted after the switch = sent, by receipts');
            $this->assertSame($total, (int) $counter->counted_diamonds, 'no diamond lost or counted twice');
            $this->assertSame(intdiv($total, self::UNIT), (int) $counter->units_paid);
            $this->assertSame($total - intdiv($total, self::UNIT) * self::UNIT, (int) $counter->counted_diamonds - (int) $counter->consumed_diamonds);
            $this->assertSame(0, bccomp(bcmul('1.0000', (string) intdiv($total, self::UNIT), 4), $this->hostBalance($host), 4), 'the wallet holds exactly the units paid');
        }
    }

    /**
     * The two named cases, deterministic, against the state the settlement
     * leaves: a gift sent BEFORE the seed is not counted again when its accrual
     * is redelivered; one sent AFTER it counts once however often it arrives.
     */
    public function test_a_gift_before_the_seed_is_not_counted_twice_and_one_after_it_counts_once(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        $this->receivedThisMonth($host, self::INITIAL);
        $this->policy(self::UNIT, '1.0000');

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $counted = fn () => (int) $this->counterOf($host)->counted_diamonds;
        $this->assertSame(self::INITIAL, $counted(), 'precondition: the settlement carried the window');

        $seedAt = Carbon::parse(DB::table('unit_target_accruals')->where('user_id', $host->id)
            ->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->max('created_at'))->getTimestamp();

        // BEFORE the seed: its bucket write is inside the carried figure.
        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'before-' . uniqid(), $seedAt - 5);
        $this->assertSame(self::INITIAL, $counted(), 'a gift the carry already counted is not counted again');

        // AFTER the seed: counted, and its redelivery is the same receipt.
        $key = 'after-' . uniqid();
        for ($delivery = 0; $delivery < 2; $delivery++) {
            $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, $key, $seedAt + 5);
        }
        $this->assertSame(self::INITIAL + 5000, $counted(), 'a gift after the seed is counted exactly once');
    }

    /**
     * The tie. unit_target_accruals.created_at and a gift's sent-at are both whole seconds, so a gift can carry the
     * very same second as the seed. A tie is resolved as "carried": a gift that really came after the seed and shares
     * its second is not lost by that, the reconciliation passes find its diamonds in the window's net figure and seed
     * them.
     */
    public function test_a_gift_sent_in_the_same_second_as_the_seed_is_not_counted_twice(): void
    {
        $this->ladder(100000000);
        $host = $this->host();
        // 40,000 + the 5,000 gift, booked in the bucket BEFORE the switch.
        $this->receivedThisMonth($host, self::INITIAL + 5000);
        $this->policy(self::UNIT, '1.0000');

        $changeId = $this->switchTo(UnitTargetSystem::UNIT);
        (new SettleTargetSystemSwitch($changeId))->handle($this->ledger());

        $counted = fn () => (int) $this->counterOf($host)->counted_diamonds;
        $this->assertSame(self::INITIAL + 5000, $counted(), 'precondition: the carry holds the gift');

        $seedAt = Carbon::parse(DB::table('unit_target_accruals')->where('user_id', $host->id)
            ->where('source_type', UnitTargetLedger::SOURCE_SWITCH_CARRY)->max('created_at'))->getTimestamp();

        $this->ledger()->accrue((int) $host->id, $this->agencyId, 5000, $changeId, UnitTargetLedger::SOURCE_GIFT, null, 'same-second-' . uniqid(), $seedAt);

        $this->assertSame(self::INITIAL + 5000, $counted(), 'the gift is inside the carry; arriving in the seed\'s own second does not count it again');
    }

    /** @return array<int, array{proc: resource, pipes: array}> */
    private function startWorkers(array $hosts, int $startAt): array
    {
        $worker = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'Concurrency'
            . DIRECTORY_SEPARATOR . 'SwitchGifts' . DIRECTORY_SEPARATOR . 'worker.php';

        $processes = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $host = $hosts[$i % count($hosts)];

            $process = proc_open([
                PHP_BINARY, $worker, DB::getDatabaseName(), (string) $host->id, (string) $this->agencyId,
                (string) self::GIFT, (string) ($startAt + ($i - 1) * 1000000), '0',
            ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

            if (is_resource($process)) {
                fclose($pipes[0]);
                $processes[] = ['proc' => $process, 'pipes' => $pipes];
            }
        }

        $this->assertCount(self::WORKERS, $processes, 'every worker process must actually start');

        return $processes;
    }

    /** @return array<int, array{exit: int, stdout: string, stderr: string}> */
    private function collect(array $processes): array
    {
        $results = [];

        foreach ($processes as $i => $entry) {
            // Drained before proc_close, or a full pipe buffer deadlocks the child.
            $stdout = stream_get_contents($entry['pipes'][1]);
            $stderr = stream_get_contents($entry['pipes'][2]);
            fclose($entry['pipes'][1]);
            fclose($entry['pipes'][2]);
            $code = proc_close($entry['proc']);
            $results[] = ['exit' => $code, 'stdout' => trim($stdout), 'stderr' => trim($stderr)];
            fwrite(STDERR, sprintf("switch-gift worker[%d] exit=%d stdout=%s stderr=%s\n", $i, $code, trim($stdout) ?: '(empty)', trim($stderr) ?: '(empty)'));
        }

        return $results;
    }
}
