<?php

namespace Tests\Feature\Queue;

use App\Support\DeadlockError;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A queue worker keeps one database connection for all its jobs. A job that deadlocks inside a nested transaction and rolls back by hand leaves
 * Laravel's counter at 2 with no transaction on the server: the next job on that worker then writes outside any transaction, and its rollback
 * undoes nothing. The deadlock here is a real one, between this process and a second one, so the class commits (TestCase puts the rows back).
 */
class DeadlockedJobLeavesTheWorkerUsableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->fail('this test needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        DB::statement('SET SESSION innodb_lock_wait_timeout = 20');
    }

    protected function tearDown(): void
    {
        // whatever a failed test left on the connection goes with it
        DB::disconnect();
        JobOfTheTest::$work = null;
        parent::tearDown();
    }

    /** one turn of the worker: the queue events the guard listens to fire around it. Returns what the job threw. */
    private function runJob(\Closure $work): ?\Throwable
    {
        JobOfTheTest::$work = $work;
        try {
            Queue::connection('sync')->push(new JobOfTheTest());
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }

    private function row(string $key): int
    {
        return (int) DB::table('settings')->insertGetId(['key' => $key, 'value' => 'untouched']);
    }

    private function valueOf(int $id): string
    {
        return (string) DB::table('settings')->where('id', $id)->value('value');
    }

    public function test_the_job_after_a_deadlocked_one_still_has_a_transaction_that_rolls_back(): void
    {
        $first = $this->row('deadlock-first');
        $second = $this->row('deadlock-second');

        $partner = proc_open(
            [PHP_BINARY, base_path('tests/Support/Scripts/deadlock_partner.php'), DB::connection()->getDatabaseName(), (string) $first, (string) $second],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $errors = tempnam(sys_get_temp_dir(), 'dlkp'), 'w']],
            $pipes,
            base_path(),
            array_merge(getenv(), ['APP_ENV' => 'testing'])
        );
        $this->assertIsResource($partner, 'could not start the other side');
        $this->assertSame('HOLDING', trim((string) fgets($pipes[1])), 'the other side holds its row: ' . file_get_contents($errors));

        $deadlock = null;
        $promisedByTheFirst = 0;
        $thrown = $this->runJob(function () use ($first, $second, $pipes, &$deadlock, &$promisedByTheFirst) {
            DB::transaction(function () use ($first, $second, $pipes, &$deadlock, &$promisedByTheFirst) {
                DB::afterCommit(function () use (&$promisedByTheFirst) {
                    $promisedByTheFirst++;
                });
                DB::table('settings')->where('id', $first)->update(['value' => 'first job']);
                fwrite($pipes[0], "go\n");

                DB::beginTransaction();
                try {
                    DB::table('settings')->where('id', $second)->update(['value' => 'first job']);
                    DB::commit();
                } catch (\Throwable $e) {
                    $deadlock = $e;
                    DB::rollBack();
                    throw $e;
                }
            });
        });

        $partnerSaid = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[0]);
        fclose($pipes[1]);
        proc_close($partner);
        $this->assertSame('DONE', $partnerSaid, 'the other side finished: ' . file_get_contents($errors));
        @unlink($errors);

        $this->assertNotNull($deadlock, 'the first job was the one MySQL ended');
        $this->assertTrue(DeadlockError::is($deadlock), 'it was a deadlock: ' . $deadlock->getMessage());
        $this->assertStringContainsString('SAVEPOINT', (string) $thrown?->getMessage(), 'and its rollback had no savepoint to go back to');
        $this->assertSame('partner', $this->valueOf($first), 'nothing of the first job stayed');

        $this->runJob(fn () => DB::transaction(function () use ($first) {
            DB::table('settings')->where('id', $first)->update(['value' => 'second job']);
            throw new \RuntimeException('the second job fails after its write');
        }));
        $this->assertSame('partner', $this->valueOf($first), 'the write of a job that failed was rolled back');
        $this->assertSame(0, DB::transactionLevel(), 'the worker is back at no transaction');

        $afterCommit = 0;
        $thrown = $this->runJob(function () use ($first, &$afterCommit) {
            DB::transaction(function () use ($first, &$afterCommit) {
                DB::table('settings')->where('id', $first)->update(['value' => 'third job']);
                DB::afterCommit(function () use (&$afterCommit) {
                    $afterCommit++;
                });
            });
        });
        $this->assertNull($thrown);
        $this->assertSame('third job', $this->valueOf($first), 'a job that succeeds is written');
        $this->assertSame(1, $afterCommit, 'and what waits for its commit runs');
        $this->assertSame(0, $promisedByTheFirst, 'what waited for the commit of the failed job never runs');
    }

    public function test_a_job_inside_another_transaction_leaves_the_connection_to_the_turn_that_opened_it(): void
    {
        $row = $this->row('deadlock-nested');
        $levelAfterTheInnerJob = null;

        $this->runJob(function () use (&$levelAfterTheInnerJob) {
            DB::beginTransaction();
            try {
                $this->runJob(function () {
                    DB::beginTransaction();
                    DB::unprepared('ROLLBACK'); // what a deadlock does on the server: the whole transaction and its savepoints are gone
                    throw new \RuntimeException('the inner job fails');
                });
            } finally {
                $levelAfterTheInnerJob = DB::transactionLevel();
            }
            throw new \RuntimeException('the outer job fails without closing anything');
        });

        $this->assertSame(2, $levelAfterTheInnerJob, 'the inner job did not drop a connection it did not open the transaction of');
        $this->assertSame(0, DB::transactionLevel(), 'the outer one did, when it ended');

        $this->runJob(fn () => DB::transaction(function () use ($row) {
            DB::table('settings')->where('id', $row)->update(['value' => 'next job']);
            throw new \RuntimeException('the next job fails after its write');
        }));
        $this->assertSame('untouched', $this->valueOf($row), 'the next job has a transaction that rolls back');
    }
}

/** A job whose work is the closure the running test gives it (a closure with references cannot go through the queue's serializer). */
class JobOfTheTest implements ShouldQueue
{
    public static ?\Closure $work = null;

    public function handle(): void
    {
        (self::$work)();
    }
}
