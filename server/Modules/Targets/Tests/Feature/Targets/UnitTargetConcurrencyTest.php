<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Helpers\Common;
use Modules\Targets\Entities\UnitTargetCounter;
use Modules\Targets\Entities\UnitTargetPayout;
use Modules\Targets\Entities\UnitTargetPolicy;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Tests\Concerns\PurgesUnitTargetPolicyTables;
use Tests\TestCase;

/**
 * No double pay under parallel gifts.
 *
 * WHY REAL PROCESSES. The engine's whole claim is that two accruals arriving at
 * the same instant cannot both pay the same unit, and that claim rests on an
 * InnoDB row lock on the counter plus UNIQUE (user_id, epoch, unit_sequence).
 * Neither can be exercised from one PHP process: a second Eloquent query in the
 * same connection never blocks on its own lock, and an assertion that passes
 * without contention is an assertion about nothing. So twenty OS processes are
 * launched with proc_open (pcntl_fork does not exist on Windows), the same
 * mechanism tests/Concurrency/AppSettingConcurrency uses.
 *
 * NO DatabaseTransactions HERE, deliberately: the fixtures have to be COMMITTED
 * or the worker processes cannot see them. Everything this test creates is
 * deleted again in tearDown, and it runs against the private schema the suite
 * is pointed at.
 *
 * THE ARITHMETIC. 20 workers x 300 diamonds = 6000 diamonds against a 1000
 * diamond unit = exactly 6 units and no remainder, whatever order they land in.
 * Six units at $10.0000 is $60.0000 in the host's wallet, $6.0000 in the
 * agency's and $3.0000 on the BD's ledger. One unit paid twice shows up as
 * $70.0000 - and the sequence numbers show it as a seventh ordinal handed out
 * for diamonds nobody received.
 */
class UnitTargetConcurrencyTest extends TestCase
{
    use PurgesUnitTargetPolicyTables;

    private const WORKERS = 20;

    private const DIAMONDS_EACH = 300;

    private const UNIT_DIAMONDS = 1000;

    private ?int $agencyId = null;

    private ?int $hostId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('row locks and a unique index are the thing under test; needs MySQL/MariaDB.');
        }

        foreach (['unit_target_counters', 'unit_target_payouts', 'unit_target_policies'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing - run the migration.");
            }
        }

        $this->refuseToRunAgainstADirtySchema();
    }

    /**
     * THIS TEST IS THE ONLY ONE HERE THAT CANNOT ROLL ITSELF BACK, so it is also
     * the only one that can be wrecked by whatever ran before it - and when it
     * is wrecked it fails as "not one gift was lost", which reads exactly like
     * a money bug in the engine.
     *
     * That is not a hypothetical. Chased down after a failure seen
     * in one full-suite run out of four (4800 of 6000 diamonds):
     *
     *   - the ENGINE does not reproduce it: 45 isolated rounds - 20 rounds of
     *     20 workers, 10 of 40, and 15 more on the older accrual-key scheme -
     *     every one of them exact on counted diamonds, receipts, units and
     *     wallet;
     *   - every occurrence was inside a suite run that was ALSO failing 21 or
     *     22 unrelated tests;
     *   - and leaving the schema switched to `unit` by a foreign process
     *     reproduces that 21-22 failure signature on demand.
     *
     * So the fault was a shared schema left dirty - by my own benchmark script,
     * as it happens - and the right answer is for this test to say so instead of
     * reporting a payment error. A dirty schema is named here, in setUp, before
     * a single diamond is counted.
     */
    private function refuseToRunAgainstADirtySchema(): void
    {
        $leftovers = [];

        if (UnitTargetSystem::current() !== UnitTargetSystem::TIERED) {
            $leftovers[] = 'the app is already on the unit system (settings.' . UnitTargetSystem::SETTING_KEY . ')';
        }

        foreach ([
            'unit_target_system_changes' => 'recorded target-system switches',
            'unit_target_policies' => 'unit target policy versions',
            'unit_target_counters' => 'host unit counters',
            'unit_target_accruals' => 'accrual receipts',
        ] as $table => $what) {
            if (Schema::hasTable($table) && ($count = DB::table($table)->count()) > 0) {
                $leftovers[] = "{$count} {$what} in {$table}";
            }
        }

        if ($leftovers !== []) {
            $this->fail(
                "This schema is not clean, so a concurrency result from it would mean nothing. Left behind: "
                . implode('; ', $leftovers)
                . '. This test commits its fixtures (twenty separate processes cannot see an open transaction), '
                . 'so it needs a schema nothing else is holding. Point it at a private database, or clear those '
                . 'rows and the switch, and run it again.'
            );
        }
    }

    protected function tearDown(): void
    {
        // The switch and the insert-only tables go back FIRST: everything below
        // is best-effort cleanup of a fixture, and a throw in the middle of it
        // must not leave the schema on the unit system, or leave a policy
        // version behind in a table the next test expects to be empty.
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        $this->purgeUnitTargetPolicyTables();

        Cache::forget(Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        Cache::forget(UnitTargetSystem::SETTING_KEY);
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        if ($this->hostId !== null) {
            DB::table('unit_target_accruals')->where('user_id', $this->hostId)->delete();
            DB::table('unit_target_payouts')->where('user_id', $this->hostId)->delete();
            DB::table('unit_target_counters')->where('user_id', $this->hostId)->delete();
            DB::table('wallet_logs')->where('user_id', $this->hostId)->delete();
            DB::table('users_wallets')->where('user_id', $this->hostId)->delete();
            DB::table('user_target_earnings')->where('user_id', $this->hostId)->delete();
            DB::table('users')->where('id', $this->hostId)->delete();
        }

        if ($this->agencyId !== null) {
            DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
            DB::table('agency_target_earnings')->where('agency_id', $this->agencyId)->delete();
            DB::table('agencies')->where('id', $this->agencyId)->delete();
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @test */
    public function twenty_parallel_accruals_pay_every_unit_exactly_once(): void
    {
        $this->givenAHostOnTheUnitSystem();

        $epoch = UnitTargetLedger::currentEpoch();
        $this->assertGreaterThan(0, $epoch, 'precondition: the unit system is on and the count is open');

        $results = $this->runWorkersInParallel($epoch);

        // THE SCHEMA MUST STILL BE THE ONE WE STARTED ON. setUp proves it was
        // clean at the door; nothing proved it stayed ours while twenty
        // processes ran against a shared server. A foreign writer flipping the
        // switch or opening a new count mid-run makes every number below
        // meaningless - and would present as a payment shortfall, which is what
        // sent the one unexplained failure (4800 of 6000) looking
        // like an engine bug. Checked BEFORE the totals, so the next occurrence
        // says which of the two it is.
        //
        // THE CACHE IS DROPPED FIRST, and that is the whole difference between
        // a check and a decoration: UnitTargetSystem::current() and
        // currentEpoch() both memoise, and both were primed by this process
        // when it built the fixture - so measured, with the reads left as they
        // were, flipping agency_target_system in the database mid-run was NOT
        // caught, and neither was a foreign counter row.
        Cache::forget(Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        Cache::forget(UnitTargetSystem::SETTING_KEY);
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        $this->assertSame(
            UnitTargetSystem::UNIT,
            UnitTargetSystem::current(),
            'the target system was changed by something else while this test was running'
        );
        $this->assertSame(
            $epoch,
            UnitTargetLedger::currentEpoch(),
            'the unit count was reopened by something else while this test was running'
        );
        $this->assertSame(
            1,
            DB::table('unit_target_system_changes')->count(),
            'another switch was recorded while this test was running'
        );
        // Counted, not read: value('user_id') has no ORDER BY, so it answered
        // with whichever row the scan reached first and a foreign counter with
        // a HIGHER id slipped past it (measured).
        $this->assertSame(
            0,
            DB::table('unit_target_counters')->whereNot('user_id', $this->hostId)->count(),
            'a counter that is not this fixture appeared while this test was running'
        );

        // "20 processes exited 0" is not proof
        // 20 accruals happened - a worker that died WHILE BOOTING (before it
        // could ever fail an accrual) used to exit 0 too (see worker.php). The
        // only thing that means "this specific delivery landed" is the positive
        // "OK <digest>" line the worker prints AFTER it has confirmed its own
        // receipt is in unit_target_accruals. Counting confirmations, not exit
        // codes, is what makes this assertion fail on a swallowed boot crash
        // instead of passing "20 for 20" over a schema six accruals short.
        $confirmations = 0;
        foreach ($results as $result) {
            if (preg_match('/^OK [0-9a-f]{32}$/m', $result['stdout']) === 1) {
                $confirmations++;
            }
        }

        $this->assertSame(
            self::WORKERS,
            $confirmations,
            'every accrual must complete; a failed or silently-crashed worker is diamonds the host never gets paid for'
        );

        $expectedUnits = intdiv(self::WORKERS * self::DIAMONDS_EACH, self::UNIT_DIAMONDS);

        $counter = UnitTargetCounter::query()->where('user_id', $this->hostId)->first();
        $this->assertNotNull($counter);

        // The receipt and the counter move in ONE transaction, so they cannot
        // disagree - and if they ever do, the next person to see this failure
        // needs the two numbers side by side rather than a bare total. Observed
        // once in a full-suite run and never reproduced in isolation (5/5
        // green), so the evidence is collected rather than guessed at.
        $receipts = DB::table('unit_target_accruals')->where('user_id', $this->hostId)->count();

        $this->assertSame(
            self::WORKERS * self::DIAMONDS_EACH,
            (int) $counter->counted_diamonds,
            "not one gift was lost (receipts written: {$receipts} of " . self::WORKERS . ')'
        );
        $this->assertSame($expectedUnits, (int) $counter->units_paid, 'not one unit was paid twice');
        $this->assertSame(0, $counter->remainder());

        $payouts = UnitTargetPayout::query()->where('user_id', $this->hostId)->orderBy('unit_sequence')->get();
        $this->assertSame($expectedUnits, (int) $payouts->sum('units_count'), 'the payout rows account for exactly the units earned');

        // The ordinals must tile 1..N with no repeat and no hole: a repeat is a
        // double pay the unique index was supposed to stop, a hole is an
        // ordinal handed out and lost.
        $ordinals = [];
        foreach ($payouts as $payout) {
            for ($i = 0; $i < (int) $payout->units_count; $i++) {
                $ordinals[] = (int) $payout->unit_sequence + $i;
            }
        }
        sort($ordinals);
        $this->assertSame(range(1, $expectedUnits), $ordinals, 'every unit ordinal was handed out exactly once');

        $expectedHost = bcmul('10.0000', (string) $expectedUnits, 4);

        $this->assertSame(
            0,
            bccomp($expectedHost, (string) DB::table('users_wallets')->where('user_id', $this->hostId)->value('balance'), 4),
            "the host's wallet holds exactly {$expectedUnits} units"
        );
        $this->assertSame(
            0,
            bccomp(bcmul('1.0000', (string) $expectedUnits, 4), (string) DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('balance'), 4),
            'and the agency exactly 10% of them'
        );

        $salary = UserTargetEarning::query()->where('user_id', $this->hostId)->sole();
        $this->assertSame(0, bccomp($expectedHost, (string) $salary->earning_usd, 4), 'one salary row carries the month, however many processes wrote it');
    }

    // ---------------------------------------------------------------- fixture

    private function givenAHostOnTheUnitSystem(): void
    {
        $this->agencyId = DB::table('agencies')->insertGetId([
            'name' => 'UNIT-CONC-' . uniqid(),
            'app_owner_id' => null,
            'type' => 1,
            'status' => 1,
            'is_frozen' => 0,
            'coins' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $host = User::factory()->create(['agency_id' => $this->agencyId, 'type_user' => 1]);
        $this->hostId = (int) $host->id;

        $now = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => self::UNIT_DIAMONDS,
            'unit_amount' => '10.0000',
            'agency_percent' => '10.00',
            'bd_percent' => '5.00',
            // the amounts, as the units page writes them: a version without them prices no unit and cannot be switched on
            'agency_amount' => '1.0000',
            'bd_amount' => '0.5000',
            'effective_from' => $now->copy(),
        ]);
        $policy->validatedAt = $now;
        $policy->save();

        UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
    }

    /**
     * @return array<int, array{exit: int, stdout: string, stderr: string}> one
     *         entry per worker, always populated - never filtered down to only
     *         the failures, because a run with zero non-zero exit codes is
     *         exactly the shape needs the stdout of to diagnose.
     */
    private function runWorkersInParallel(int $epoch): array
    {
        $worker = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'Concurrency'
            . DIRECTORY_SEPARATOR . 'UnitTargetPayout' . DIRECTORY_SEPARATOR . 'worker.php';

        $processes = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $command = [
                PHP_BINARY,
                $worker,
                DB::getDatabaseName(),
                (string) $this->hostId,
                (string) $this->agencyId,
                (string) self::DIAMONDS_EACH,
                (string) $epoch,
            ];

            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes);

            if (is_resource($process)) {
                fclose($pipes[0]);
                $processes[] = ['proc' => $process, 'pipes' => $pipes];
            }
        }

        $this->assertCount(self::WORKERS, $processes, 'every worker process must actually start');

        $results = [];

        foreach ($processes as $i => $entry) {
            // Drained before proc_close, or a full pipe buffer deadlocks the child.
            $stdout = stream_get_contents($entry['pipes'][1]);
            $stderr = stream_get_contents($entry['pipes'][2]);
            fclose($entry['pipes'][1]);
            fclose($entry['pipes'][2]);

            $code = proc_close($entry['proc']);
            $results[] = ['exit' => $code, 'stdout' => $stdout, 'stderr' => $stderr];

            // Always printed, not only on a non-zero exit: a worker that dies
            // WHILE BOOTING used to exit 0 (see worker.php), so "exit === 0"
            // was never a safe reason to stay quiet about a worker's output.
            fwrite(STDERR, sprintf(
                "unit-target worker[%d] exit=%d stdout=%s stderr=%s\n",
                $i,
                $code,
                trim($stdout) === '' ? '(empty)' : trim($stdout),
                trim($stderr) === '' ? '(empty)' : trim($stderr)
            ));
        }

        return $results;
    }
}
