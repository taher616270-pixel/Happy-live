<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Outbox;

use App\Jobs\RunOutboxJob;
use App\Models\User;
use App\Support\Outbox\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftFrameOutbox;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The room is told about a paid gift by an effect-outbox row written in the transaction that takes the coins (owner, 2026-11-20: the gift is not sent to
 * the room before the balance is taken, and the sender sees it at once from its own tap).
 *
 * Read off the room's publish (the SendRoomDataJob pushes) and the outbox tables, with a real GiftLogService::sendGift:
 *   - nothing is published by the request, only by the row's worker, and a send that rolls back leaves no row and no frame;
 *   - a row run twice (the worker died after the publish, before it marked the step) publishes once;
 *   - the rows of one sender are published in the order they were written, and a row held by a dead worker holds the next one back for the lease, no longer.
 * Queue::fake() holds the worker back; the tests run the rows themselves, the way the worker does.
 */
class GiftFrameOutboxTest extends RegressionTestCase
{
    use GiftFrameOutboxRows;

    private User $sender;

    private int $roomId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberFrameRowFloor();
        Queue::fake();
        Cache::flush();
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        $owner = User::factory()->create();
        $this->sender = User::factory()->create(['coin_balance' => 100000]);
        $this->roomId = DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'QA-ROOM', 'type' => 'audio',
            'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Modules\VoiceRooms\Gifts\Support\RoomRank::rebuild($this->roomId, 0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function send(): string
    {
        $gift = Gift::factory()->create(['name' => 'QA-OUTBOX-GIFT', 'price' => 500, 'type' => 1, 'vip_level' => 0, 'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga']);
        $receiver = User::factory()->create();
        $request = Request::create('/', 'POST', ['place_id' => $this->roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id]);
        $request->setUserResolver(fn () => $this->sender);
        $sent = app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());

        return (string) $sent['frame_id'];
    }

    private function rowId(string $frameId): int
    {
        return (int) DB::table('effect_outbox')->where('kind', GiftFrameOutbox::KIND)->where('batch_key', $frameId)->value('id');
    }

    /** @return list<string> the frame_id of every gift frame published to the room so far, in publish order */
    private function publishedFrameIds(): array
    {
        $ids = [];
        foreach (Queue::pushedJobs()[SendRoomDataJob::class] ?? [] as $pushed) {
            $prop = new \ReflectionProperty($pushed['job'], 'jsonFrames');
            $prop->setAccessible(true);
            foreach ($prop->getValue($pushed['job']) as $json) {
                $content = json_decode($json, true)['messageContent'] ?? [];
                if (isset($content['frame_id'])) {
                    $ids[] = $content['frame_id'];
                }
            }
        }

        return $ids;
    }

    public function test_the_request_publishes_nothing_and_leaves_one_row_with_the_money(): void
    {
        $before = (int) $this->sender->fresh()->coin_balance;
        $frameId = $this->send();

        $this->assertLessThan($before, (int) $this->sender->fresh()->coin_balance, 'the coins were taken');
        $this->assertSame([], $this->publishedFrameIds(), 'the request itself publishes nothing');
        $row = DB::table('effect_outbox')->where('id', $this->rowId($frameId))->first();
        $this->assertSame('pending', $row->status);
        $this->assertSame((int) $this->sender->id, (int) $row->subject_id);
        $this->assertSame(['publish'], json_decode($row->steps, true));
    }

    public function test_a_send_that_rolls_back_leaves_no_row_and_no_frame(): void
    {
        $fired = false;
        DB::connection()->beforeExecuting(function ($query) use (&$fired) {
            if (! $fired && str_contains($query, 'insert into `gift_logs`')) {
                $fired = true;
                throw new \RuntimeException('QA: died before the gift_logs row');
            }
        });
        try {
            $this->send();
        } catch (\Throwable) {
        }

        $this->assertTrue($fired, 'the seam never fired, so this proves nothing');
        $this->assertSame(0, $this->frameRowCount());
        $this->assertSame([], $this->publishedFrameIds());
    }

    public function test_the_worker_publishes_the_frame_once_even_when_the_row_runs_again(): void
    {
        $frameId = $this->send();
        $id = $this->rowId($frameId);

        $this->assertSame('done', Outbox::run($id));
        $this->assertSame([$frameId], $this->publishedFrameIds());

        // the worker died after the publish, before the step was marked: the same work is picked up again
        DB::table('effect_outbox_steps')->where('outbox_id', $id)->delete();
        DB::table('effect_outbox')->where('id', $id)->update(['status' => 'pending', 'next_attempt_at' => null, 'done_at' => null]);

        $this->assertSame('done', Outbox::run($id));
        $this->assertSame([$frameId], $this->publishedFrameIds(), 'published once, not twice');
    }

    public function test_when_even_the_published_marker_is_lost_the_second_frame_carries_the_same_frame_id(): void
    {
        $frameId = $this->send();
        $id = $this->rowId($frameId);
        Outbox::run($id);
        DB::table('effect_outbox_steps')->where('outbox_id', $id)->delete();
        DB::table('effect_outbox')->where('id', $id)->update(['status' => 'pending', 'next_attempt_at' => null]);
        Cache::forget('gift_frame_published:' . $frameId);

        Outbox::run($id);

        $this->assertSame([$frameId, $frameId], $this->publishedFrameIds(), 'the one window left: the clients drop the second by this id');
    }

    public function test_one_sender_is_published_in_the_order_the_gifts_were_written(): void
    {
        $first = $this->send();
        $second = $this->send();
        [$id1, $id2] = [$this->rowId($first), $this->rowId($second)];

        $this->assertSame('waiting', Outbox::run($id2), 'the second is not published while the first is on its way');
        $this->assertSame([], $this->publishedFrameIds());
        $this->assertSame('pending', DB::table('effect_outbox')->where('id', $id2)->value('status'));

        // what the send itself dispatched is forgotten: the only way the second row is told to a worker now is the first one finishing
        Queue::fake();
        $this->assertSame('done', Outbox::run($id1));
        Queue::assertPushed(RunOutboxJob::class, fn ($job) => $job->outboxId === $id2);
        $this->assertSame('done', Outbox::run($id2));

        $this->assertSame([$first, $second], $this->publishedFrameIds());
    }

    public function test_a_row_a_dead_worker_left_running_holds_the_next_one_back_only_for_the_lease(): void
    {
        $first = $this->send();
        $second = $this->send();
        [$id1, $id2] = [$this->rowId($first), $this->rowId($second)];
        $this->assertLessThanOrEqual(10, GiftFrameOutbox::LEASE_SECONDS, 'seconds, not minutes');

        // the worker took the first row and died: running, its lease a few seconds from now
        DB::table('effect_outbox')->where('id', $id1)->update(['status' => 'running', 'attempts' => 1, 'lease_until' => now()->addSeconds(GiftFrameOutbox::LEASE_SECONDS)]);
        $this->assertSame('waiting', Outbox::run($id2));
        $this->assertSame([], $this->publishedFrameIds());

        Carbon::setTestNow(now()->addSeconds(GiftFrameOutbox::LEASE_SECONDS + 1));

        $this->assertSame('done', Outbox::run($id2), 'the lease is over: the next gift is published at once, without waiting for the sweeper');
        $this->assertSame([$second], $this->publishedFrameIds());

        // and the sweeper takes the dead one back and publishes it
        $this->assertSame('done', Outbox::run($id1));
        $this->assertSame([$second, $first], $this->publishedFrameIds());
    }

    public function test_a_gift_is_not_published_before_the_one_sent_before_it_even_when_that_one_is_waiting_out_a_backoff(): void
    {
        $first = $this->send();
        $second = $this->send();
        [$id1, $id2] = [$this->rowId($first), $this->rowId($second)];

        // the first one failed once (the room's engine did not answer): pending, its next try a minute away
        DB::table('effect_outbox')->where('id', $id1)->update(['status' => 'pending', 'attempts' => 1, 'next_attempt_at' => now()->addMinute(), 'last_error' => 'publish: engine down']);
        Carbon::setTestNow(now()->addSeconds(GiftFrameOutbox::LEASE_SECONDS * 3));

        $this->assertSame('waiting', Outbox::run($id2), 'the newer gift went out while the older one was only waiting for its retry');
        $this->assertSame([], $this->publishedFrameIds());

        Carbon::setTestNow(now()->addMinute());
        $this->assertSame('done', Outbox::run($id1));
        $this->assertSame('done', Outbox::run($id2));

        $this->assertSame([$first, $second], $this->publishedFrameIds());
    }

    public function test_a_worker_takes_the_row_for_the_short_lease(): void
    {
        $frameId = $this->send();
        $id = $this->rowId($frameId);

        Outbox::run($id);
        $lease = null;
        // the lease is taken by the claim and renewed after each step: read it off a second row claimed and left in flight
        $next = $this->send();
        $nextId = $this->rowId($next);
        DB::connection()->beforeExecuting(function ($query) use ($nextId, &$lease) {
            if ($lease === null && str_contains($query, 'effect_outbox_steps')) {
                $lease = (int) Carbon::now()->diffInSeconds(Carbon::parse(DB::table('effect_outbox')->where('id', $nextId)->value('lease_until')), false);
            }
        });
        Outbox::run($nextId);

        $this->assertNotNull($lease);
        $this->assertLessThanOrEqual(GiftFrameOutbox::LEASE_SECONDS, $lease);
        $this->assertGreaterThan(0, $lease);
    }
}
