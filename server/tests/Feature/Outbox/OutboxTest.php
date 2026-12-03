<?php

namespace Tests\Feature\Outbox;

use App\Jobs\RunOutboxJob;
use App\Models\User;
use App\Support\Outbox\Outbox;
use App\Support\Outbox\OutboxSteps;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The effect outbox (App\Support\Outbox): what a request owes after it answered is one row written in the request's transaction, run step by step by a
 * worker, and picked up again by the sweeper.
 *
 * The steps here are the smallest honest effect: credit a user's coins. Each property is read off the user's balance and the outbox tables, not off a flag:
 * a step that died after writing leaves no coins, a step that returned is never run again, two runners of one row credit once.
 *
 * One transaction wraps each test (begun by hand: the test opens its own balance column first, and a DDL statement commits); a real commit (a worker
 * dying between two commits) is not reproduced, the transaction a step runs in is. The balance is a column this test adds to users and drops again:
 * the base has no coin column of its own (the Wallet feature owns it), and the outbox is base code that has to be tested without any feature.
 */
class OutboxTest extends TestCase
{
    private const KIND = 'outbox_test';

    private const BALANCE = 'jt_outbox_coins';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('users', self::BALANCE)) {
            Schema::table('users', fn ($t) => $t->unsignedBigInteger(self::BALANCE)->default(0));
        }
        DB::beginTransaction();
        // the queue here is sync: an enqueued row would run the moment it is written, before the test drives it
        Queue::fake();
        // a test that committed gift sends for real leaves its rows in the shared database: this test counts the rows it made (rolled back with it)
        DB::table('effect_outbox_steps')->delete();
        DB::table('effect_outbox')->delete();
        OutboxSteps::forget(self::KIND);
        $this->user = User::factory()->create(['notification_id' => null, self::BALANCE => 0]);
    }

    protected function tearDown(): void
    {
        OutboxSteps::forget(self::KIND);
        try {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if (Schema::hasColumn('users', self::BALANCE)) {
                Schema::table('users', fn ($t) => $t->dropColumn(self::BALANCE));
            }
        } finally {
            parent::tearDown();
        }
    }

    private function credit(int $coins): \Closure
    {
        return function (array $payload) use ($coins) {
            DB::table('users')->where('id', $payload['user'])->increment(self::BALANCE, $coins);
        };
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->user->id)->value(self::BALANCE);
    }

    private function enqueue(string $batch, array $steps, string $queue = 'default'): int
    {
        $this->assertTrue(Outbox::enqueue(self::KIND, $batch, ['user' => $this->user->id], $steps, (int) $this->user->id, $queue));

        return (int) DB::table('effect_outbox')->where('kind', self::KIND)->where('batch_key', $batch)->value('id');
    }

    private function row(int $id): object
    {
        return DB::table('effect_outbox')->where('id', $id)->first();
    }

    public function test_the_row_is_written_and_rolled_back_with_the_transaction_it_belongs_to(): void
    {
        OutboxSteps::register(self::KIND, 'credit', $this->credit(10));

        try {
            DB::transaction(function () {
                $this->enqueue('b-rollback', ['credit']);
                throw new \RuntimeException('the request failed after it wrote its row');
            });
        } catch (\RuntimeException $e) {
        }

        $this->assertSame(0, DB::table('effect_outbox')->where('batch_key', 'b-rollback')->count(), 'the row of a rolled-back request stayed: its effects would run for a send that never happened');
    }

    public function test_the_same_batch_key_owes_once(): void
    {
        $first = $this->enqueue('b-once', ['credit']);

        $this->assertFalse(Outbox::enqueue(self::KIND, 'b-once', ['user' => $this->user->id], ['credit']), 'a repeated batch wrote a second row');
        $this->assertSame(1, DB::table('effect_outbox')->where('batch_key', 'b-once')->count());
        $this->assertSame($first, (int) DB::table('effect_outbox')->where('batch_key', 'b-once')->value('id'));
    }

    public function test_a_row_runs_its_steps_once_and_a_second_run_does_nothing(): void
    {
        OutboxSteps::register(self::KIND, 'credit', $this->credit(10));
        $id = $this->enqueue('b-run', ['credit']);

        $this->assertSame('done', Outbox::run($id));
        $this->assertSame('skipped', Outbox::run($id));

        $this->assertSame(10, $this->balance(), 'the step ran more than once');
        $this->assertSame('done', $this->row($id)->status);
        $this->assertNotNull($this->row($id)->done_at);
        $this->assertSame(1, DB::table('effect_outbox_steps')->where('outbox_id', $id)->where('status', 'done')->count());
    }

    public function test_a_step_that_died_after_writing_leaves_nothing_and_runs_again_to_credit_once(): void
    {
        $dies = true;
        OutboxSteps::register(self::KIND, 'credit', function (array $payload) use (&$dies) {
            DB::table('users')->where('id', $payload['user'])->increment(self::BALANCE, 10);
            if ($dies) {
                throw new \RuntimeException('died after the write');
            }
        });
        $id = $this->enqueue('b-died', ['credit']);

        $this->assertSame('pending', Outbox::run($id));
        $this->assertSame(0, $this->balance(), 'the write of a step that died stayed: the retry would credit twice');
        $this->assertSame(0, DB::table('effect_outbox_steps')->where('outbox_id', $id)->count(), 'a step that died is recorded as done');
        $this->assertNotNull($this->row($id)->next_attempt_at, 'a failed row has to say when it is tried again');
        $this->assertStringContainsString('died after the write', (string) $this->row($id)->last_error);

        $dies = false;
        DB::table('effect_outbox')->where('id', $id)->update(['next_attempt_at' => now()->subSecond()]);
        $this->assertSame('done', Outbox::run($id));

        $this->assertSame(10, $this->balance(), 'the retried step must credit exactly once');
    }

    public function test_a_failing_step_does_not_stop_the_others_and_only_it_is_run_again(): void
    {
        $ran = ['a' => 0, 'b' => 0, 'c' => 0];
        $bFails = true;
        foreach (['a', 'b', 'c'] as $step) {
            OutboxSteps::register(self::KIND, $step, function (array $payload) use ($step, &$ran, &$bFails) {
                $ran[$step]++;
                if ($step === 'b' && $bFails) {
                    throw new \RuntimeException('b is down');
                }
            });
        }
        $id = $this->enqueue('b-indep', ['a', 'b', 'c']);

        $this->assertSame('pending', Outbox::run($id));
        $this->assertSame(['a' => 1, 'b' => 1, 'c' => 1], $ran, 'c did not run because b failed');

        $bFails = false;
        DB::table('effect_outbox')->where('id', $id)->update(['next_attempt_at' => now()->subSecond()]);
        $this->assertSame('done', Outbox::run($id));

        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 1], $ran, 'a step that was done ran again');
    }

    public function test_two_runners_of_one_row_credit_once(): void
    {
        OutboxSteps::register(self::KIND, 'credit', $this->credit(10));
        $id = $this->enqueue('b-lease', ['credit']);

        // the first runner holds the lease: the second is refused
        DB::table('effect_outbox')->where('id', $id)->update(['status' => 'running', 'lease_until' => now()->addSeconds(30)]);
        $this->assertSame('skipped', Outbox::run($id), 'a row under a live lease was run by a second worker');
        $this->assertSame(0, $this->balance());

        // the lease ran out while the first was still going, and the first already did the step: the second finds its "done" row
        DB::table('effect_outbox_steps')->insert(['outbox_id' => $id, 'step' => 'credit', 'status' => 'done', 'created_at' => now()]);
        DB::table('effect_outbox')->where('id', $id)->update(['lease_until' => now()->subSecond()]);
        $this->assertSame('done', Outbox::run($id));

        $this->assertSame(0, $this->balance(), 'a step with a done row was run again');
    }

    public function test_a_step_another_worker_finished_while_this_one_ran_the_step_before_it_is_not_run_again(): void
    {
        // the worker read the row's done steps once, then ran 'first'; during it a second worker (the lease had run out) did 'second' and wrote its done row
        OutboxSteps::register(self::KIND, 'first', function (array $payload) use (&$id) {
            DB::table('effect_outbox_steps')->insert(['outbox_id' => $id, 'step' => 'second', 'status' => 'done', 'created_at' => now()]);
            DB::table('users')->where('id', $payload['user'])->increment(self::BALANCE, 10);
        });
        OutboxSteps::register(self::KIND, 'second', $this->credit(10));
        $id = $this->enqueue('b-race', ['first', 'second']);

        $this->assertSame('done', Outbox::run($id));

        $this->assertSame(10, $this->balance(), 'the step the other worker already did was run a second time: the unique done row is what must stop it');
    }

    public function test_a_step_nobody_registered_is_skipped_and_the_row_finishes(): void
    {
        OutboxSteps::register(self::KIND, 'credit', $this->credit(10));
        $id = $this->enqueue('b-unknown', ['credit', 'a_feature_that_is_closed']);

        $this->assertSame('done', Outbox::run($id));
        $this->assertSame(10, $this->balance());
    }

    public function test_a_step_that_keeps_failing_gives_up_after_the_attempts_unless_somebody_is_owed(): void
    {
        OutboxSteps::register(self::KIND, 'plain', fn () => throw new \RuntimeException('always'));
        OutboxSteps::register(self::KIND, 'owed', fn () => throw new \RuntimeException('always'), neverGiveUp: true);
        $plain = $this->enqueue('b-plain', ['plain']);
        $owed = $this->enqueue('b-owed', ['owed']);

        foreach ([$plain, $owed] as $id) {
            DB::table('effect_outbox')->where('id', $id)->update(['attempts' => Outbox::MAX_ATTEMPTS - 1]);
        }

        $this->assertSame('failed', Outbox::run($plain));
        $this->assertSame('pending', Outbox::run($owed), 'what somebody is owed was given up');
        $this->assertSame('failed', $this->row($plain)->status);
        $this->assertSame('pending', $this->row($owed)->status);

        $this->assertTrue(Outbox::retry($plain));
        $this->assertSame('pending', $this->row($plain)->status);
        $this->assertSame(0, (int) $this->row($plain)->attempts);
        $this->assertFalse(Outbox::retry($owed), 'a row that is not failed was reset');
    }

    public function test_an_at_most_once_step_is_claimed_first_and_not_run_again_when_it_died(): void
    {
        $runs = 0;
        OutboxSteps::register(self::KIND, 'redis', function () use (&$runs) {
            $runs++;
            throw new \RuntimeException('redis is down');
        }, atMostOnce: true);
        $id = $this->enqueue('b-once-only', ['redis']);

        $this->assertSame('done', Outbox::run($id), 'an at-most-once failure keeps the row pending for ever');
        $this->assertSame(1, $runs);
        $this->assertSame('failed', DB::table('effect_outbox_steps')->where('outbox_id', $id)->value('status'));
        $this->assertStringContainsString('not run again', (string) $this->row($id)->last_error);
    }

    public function test_the_sweeper_dispatches_only_the_rows_nobody_is_working_on_and_prunes_the_old_done_ones(): void
    {
        OutboxSteps::register(self::KIND, 'credit', $this->credit(10));

        $due = $this->enqueue('s-due', ['credit'], 'gift-effects');
        $fresh = $this->enqueue('s-fresh', ['credit']);
        $leased = $this->enqueue('s-leased', ['credit']);
        $lost = $this->enqueue('s-lost', ['credit']);
        $waiting = $this->enqueue('s-waiting', ['credit']);
        $oldDone = $this->enqueue('s-old-done', ['credit']);
        Outbox::run($oldDone);

        $old = now()->subMinutes(5);
        DB::table('effect_outbox')->whereIn('id', [$due, $leased, $lost, $waiting])->update(['created_at' => $old]);
        DB::table('effect_outbox')->where('id', $leased)->update(['status' => 'running', 'lease_until' => now()->addSeconds(30)]);
        DB::table('effect_outbox')->where('id', $lost)->update(['status' => 'running', 'lease_until' => now()->subSeconds(5)]);
        DB::table('effect_outbox')->where('id', $waiting)->update(['next_attempt_at' => now()->addMinutes(3)]);
        DB::table('effect_outbox')->where('id', $oldDone)->update(['done_at' => now()->subDays(Outbox::KEEP_DONE_DAYS + 1)]);

        Queue::fake(); // forget what writing the rows told the queue: only the sweeper's own dispatches count

        $result = Outbox::sweep();

        $this->assertSame(2, $result['dispatched'], 'the sweeper dispatched a row somebody is working on, one not due, or one too fresh');
        Queue::assertPushed(RunOutboxJob::class, fn (RunOutboxJob $job) => $job->outboxId === $due && $job->queue === 'gift-effects');
        Queue::assertPushed(RunOutboxJob::class, fn (RunOutboxJob $job) => $job->outboxId === $lost);
        Queue::assertNotPushed(RunOutboxJob::class, fn (RunOutboxJob $job) => in_array($job->outboxId, [$fresh, $leased, $waiting], true));
        $this->assertSame(1, $result['pruned']);
        $this->assertSame(0, DB::table('effect_outbox')->where('id', $oldDone)->count());
        $this->assertSame(0, DB::table('effect_outbox_steps')->where('outbox_id', $oldDone)->count(), 'the steps of a pruned row stayed');
    }

    public function test_the_row_is_told_to_a_worker_after_the_commit(): void
    {
        $id = $this->enqueue('b-dispatch', ['credit'], 'gift-effects');

        // the dispatch waits for the commit of the transaction the row was written in (DB::afterCommit): inside the test's open one nothing is pushed yet
        Queue::assertNothingPushed();
        DB::commit();

        Queue::assertPushed(RunOutboxJob::class, fn (RunOutboxJob $job) => $job->outboxId === $id && $job->queue === 'gift-effects');
    }
}
