<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Outbox;

use App\Jobs\RunOutboxJob;
use App\Support\Outbox\Outbox;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Gifts\Services\GiftFrameOutbox;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Tests\TestCase;

class ProbeQueue extends BaseQueue implements QueueContract
{
    public static array $pushed = [];
    public static array $failFor = [];

    public function __construct(array $config = [])
    {
        $this->dispatchAfterCommit = $config["after_commit"] ?? null;
    }

    public function size($queue = null) { return 0; }
    public function pendingSize($queue = null) { return 0; }
    public function delayedSize($queue = null) { return 0; }
    public function reservedSize($queue = null) { return 0; }
    public function creationTimeOfOldestPendingJob($queue = null) { return null; }
    public function push($job, $data = '', $queue = null)
    {
        return $this->enqueueUsing($job, $this->createPayload($job, $queue, $data), $queue, null, fn () => $this->rec($job, 0));
    }
    public function pushRaw($payload, $queue = null, array $options = []) { return null; }
    public function later($delay, $job, $data = '', $queue = null)
    {
        return $this->enqueueUsing($job, $this->createPayload($job, $queue, $data), $queue, $delay, fn () => $this->rec($job, (int) $delay));
    }
    public function pop($queue = null) { return null; }
    private function rec($job, int $delay)
    {
        $cls = is_object($job) ? get_class($job) : (string) $job;
        if (in_array($cls, self::$failFor, true)) {
            throw new \RuntimeException('redis blip');
        }
        self::$pushed[] = ['class' => $cls, 'job' => $job, 'delay' => $delay];
        return 'id';
    }
}

/**
 * The outbox on a queue that behaves like the real one (Adam's probe queue: it defers a push to after the commit the way `after_commit` connections do, and
 * can fail a push like a Redis blip): the frame is not lost when its publish push fails after the step committed, a newer gift tells the older pending
 * one to a worker and looks again in seconds, a failed attempt schedules its own look, waiting costs no attempt, a deadlock retry leaves one row.
 */
class GiftFrameOutboxQueueTest extends TestCase
{
    private const SENDER = 9000001;

    protected function setUp(): void
    {
        parent::setUp();
        ProbeQueue::$pushed = [];
        ProbeQueue::$failFor = [];
        app('queue')->addConnector('outboxprobe', fn () => new class implements ConnectorInterface {
            public function connect(array $config) { return new ProbeQueue($config); }
        });
        config(['queue.default' => 'outboxprobe',
            'queue.connections.outboxprobe' => ['driver' => 'outboxprobe', 'after_commit' => true],
            'queue.connections.roomFrames.driver' => 'outboxprobe', 'queue.connections.roomFrames.after_commit' => true]);
        GiftFrameOutbox::register();
        Cache::flush();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->wipe();
        parent::tearDown();
    }

    private function wipe(): void
    {
        // every room_frame row, not only this sender's: a row a test that committed for real left (or a killed run) for the same sender holds the new ones back
        $ids = DB::table('effect_outbox')->where('kind', 'room_frame')->pluck('id')->all();
        DB::table('effect_outbox_steps')->whereIn('outbox_id', $ids)->delete();
        DB::table('effect_outbox')->whereIn('id', $ids)->delete();
    }

    private function enqueue(string $frameId): int
    {
        DB::transaction(fn () => GiftFrameOutbox::enqueue($frameId, 777, self::SENDER, 'room', ['{"messageContent":{"frame_id":"' . $frameId . '"}}'], null));

        return (int) DB::table('effect_outbox')->where('kind', 'room_frame')->where('batch_key', $frameId)->value('id');
    }

    private function pushed(string $class): array
    {
        return array_values(array_filter(ProbeQueue::$pushed, fn ($p) => $p['class'] === $class));
    }

    public function test_control_the_probe_sees_a_committed_dispatch_and_one_publish(): void
    {
        $id = $this->enqueue('qa-ctl-' . uniqid());
        $this->assertCount(1, $this->pushed(RunOutboxJob::class), 'the dispatch happens after the commit');
        $this->assertSame('done', Outbox::run($id));
        $this->assertCount(1, $this->pushed(SendRoomDataJob::class));
    }

    /** F1: the publish IS a deferred (after-commit) queue push; if it throws after the step committed, the retry skips the step and the frame is gone */
    public function test_F1_a_blip_on_the_after_commit_push_does_not_lose_the_frame(): void
    {
        $id = $this->enqueue('qa-f1-' . uniqid());
        ProbeQueue::$failFor = [SendRoomDataJob::class];
        $first = Outbox::run($id);
        ProbeQueue::$failFor = [];
        Carbon::setTestNow(now()->addMinutes(10));
        $second = Outbox::run($id);

        $this->assertCount(1, $this->pushed(SendRoomDataJob::class), 'the room never got the frame of a paid gift');
    }

    /** gap: the first dispatch was lost; a newer gift runs and finds the older pending. Does it tell the older to a worker, or only wait for the sweeper? */
    public function test_G1_a_newer_gift_that_finds_the_older_one_never_dispatched_tells_it_to_a_worker(): void
    {
        ProbeQueue::$failFor = [RunOutboxJob::class];
        $older = $this->enqueue('qa-g1a-' . uniqid());
        ProbeQueue::$failFor = [];
        $newer = $this->enqueue('qa-g1b-' . uniqid());
        Carbon::setTestNow(now()->addSeconds(10)); // the newer row first looks at the older one a few seconds after the send
        $this->assertSame('waiting', Outbox::run($newer));
        $told = array_filter($this->pushed(RunOutboxJob::class), fn ($p) => $p['job']->outboxId === $older);

        $this->assertNotEmpty($told, 'the older row was never told to a worker: it waits for the sweeper (30-90 s)');
    }

    /** the ordering must not hold a sender's gifts back for long, whatever happened to the older row */
    public function test_P1_how_long_can_a_failing_older_row_hold_the_next_gift(): void
    {
        $older = $this->enqueue('qa-p1a-' . uniqid());
        $newer = $this->enqueue('qa-p1b-' . uniqid());
        DB::table('effect_outbox')->where('id', $older)->update(['status' => 'pending', 'attempts' => 7, 'next_attempt_at' => now()->addSeconds(300), 'last_error' => 'x']);
        Carbon::setTestNow(now()->addSeconds(120));

        $this->assertNotSame('waiting', Outbox::run($newer), 'two minutes after the older failed, the newer gift is still held');
    }

    /** G2: a publish that failed once: who runs its retry at the backoff time? only the sweeper unless the failure itself schedules the look */
    public function test_G2_a_failed_attempt_schedules_its_own_next_look(): void
    {
        $id = $this->enqueue('qa-g2-' . uniqid());
        ProbeQueue::$pushed = [];
        ProbeQueue::$failFor = [SendRoomDataJob::class];
        $this->assertSame('pending', Outbox::run($id));
        ProbeQueue::$failFor = [];
        $again = array_filter($this->pushed(RunOutboxJob::class), fn ($p) => $p['job']->outboxId === $id && $p['delay'] > 0);

        $this->assertNotEmpty($again, 'the retry waits for the sweeper (30-90 s) instead of a delayed job at the backoff time');
    }

    /** R1: a deadlock retry (attempts: 3) must leave exactly one row, the second attempt's, and dispatch only that one */
    public function test_R1_a_deadlock_retry_leaves_one_row_and_one_dispatch(): void
    {
        $n = 0;
        $frames = [];
        DB::transaction(function () use (&$n, &$frames) {
            $frameId = 'qa-r1-' . uniqid() . '-' . $n;
            $frames[] = $frameId;
            GiftFrameOutbox::enqueue($frameId, 777, self::SENDER, 'room', ['{}'], null);
            if (++$n === 1) {
                throw new \Illuminate\Database\QueryException('mysql', 'update users', [], new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        }, 3);

        $this->assertSame(2, $n, 'the closure was retried');
        $this->assertSame(0, DB::table('effect_outbox')->where('batch_key', $frames[0])->count(), 'the rolled back attempt left no row');
        $this->assertSame(1, DB::table('effect_outbox')->where('batch_key', $frames[1])->count());
        $this->assertCount(1, $this->pushed(RunOutboxJob::class), 'one dispatch, for the committed row only');
        $this->assertSame((int) DB::table('effect_outbox')->where('batch_key', $frames[1])->value('id'), $this->pushed(RunOutboxJob::class)[0]['job']->outboxId);
    }

    public function test_A1_waiting_for_the_older_row_does_not_eat_the_attempts(): void
    {
        $older = $this->enqueue('qa-a1a-' . uniqid());
        $newer = $this->enqueue('qa-a1b-' . uniqid());
        DB::table('effect_outbox')->where('id', $older)->update(['status' => 'pending', 'attempts' => 1, 'next_attempt_at' => now()->addHour(), 'last_error' => 'x']);
        for ($i = 0; $i < 9; $i++) {
            $this->assertSame('waiting', Outbox::run($newer));
        }

        $this->assertSame(0, (int) DB::table('effect_outbox')->where('id', $newer)->value('attempts'), 'nine looks at a row that is not its turn left it nine attempts nearer giving up');
    }

    public function test_D1_a_waiting_row_asks_for_a_second_look_later(): void
    {
        $older = $this->enqueue('qa-d1a-' . uniqid());
        $newer = $this->enqueue('qa-d1b-' . uniqid());
        DB::table('effect_outbox')->where('id', $older)->update(['status' => 'pending', 'attempts' => 1, 'next_attempt_at' => now()->addHour(), 'last_error' => 'x']);
        ProbeQueue::$pushed = [];
        $this->assertSame('waiting', Outbox::run($newer));
        $later = array_filter($this->pushed(RunOutboxJob::class), fn ($p) => $p['job']->outboxId === $newer && $p['delay'] > 0);

        $this->assertNotEmpty($later, 'a waiting row that never looks again waits for the sweeper');
    }

    public function test_S1_a_running_row_with_a_live_lease_is_not_claimed_again(): void
    {
        $id = $this->enqueue('qa-s1-' . uniqid());
        DB::table('effect_outbox')->where('id', $id)->update(['status' => 'running', 'lease_until' => now()->addSeconds(5)]);
        $this->assertSame('skipped', Outbox::run($id));
        $this->assertCount(0, $this->pushed(SendRoomDataJob::class));
    }

    public function test_S2_lease_over_while_the_first_still_works_the_step_runs_once(): void
    {
        $id = $this->enqueue('qa-s2-' . uniqid());
        DB::table('effect_outbox')->where('id', $id)->update(['status' => 'running', 'lease_until' => now()->subSecond()]);
        DB::table('effect_outbox_steps')->insert(['outbox_id' => $id, 'step' => 'publish', 'status' => 'done', 'created_at' => now()]);
        $this->assertSame('done', Outbox::run($id));
        $this->assertCount(0, $this->pushed(SendRoomDataJob::class), 'the step is already done: nothing is published twice');
    }
}
