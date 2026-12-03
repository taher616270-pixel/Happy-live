<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Tests\TestCase;

/**
 * A gift sent in a room reaches the room: the `showGifts` frame (the animation, the gift line) is published once the send has committed.
 *
 * The closure that publishes it ran after the commit read `$room` without taking it in, so it threw `Undefined variable $room`; the catch
 * around it logged 'in-room gift effect dispatch failed' and went on, and no frame was ever published while the gift was paid for. A real
 * send over HTTP, committed for real (the closure runs after the commit): the frame is queued, and nothing is logged as failed.
 */
class GiftFrameIsPublishedAfterCommitTest extends TestCase
{
    use GiftFrameOutboxRows;

    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\Gifts\Tests\Support\RequiresFeatures;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    /** @var array<string, mixed> */
    private array $calls = [];

    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberFrameRowFloor();
        $this->requireFeatures('VoiceRooms');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The send commits for real: it needs a real DB connection.');
        }

        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
        Cache::flush();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        $this->forgetTheFrameRows();
        parent::tearDown();
    }

    public function test_the_gift_frame_is_queued_for_the_room_after_the_commit_and_nothing_is_logged_as_failed(): void
    {
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = $message->level . ': ' . $message->message;
        });

        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 5000]);
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = User::factory()->create(['notification_id' => null, 'agency_id' => 0]);
        $gift = Gift::factory()->create([
            'name' => 'FRAME-' . uniqid(), 'price' => 500, 'type' => 1, 'vip_level' => 0,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = $this->rooms[] = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'FRAME-ROOM',
            'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($sender);
        $answer = $this->postJson('/api/gifts/send', ['id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id, 'place_id' => $room], ['Idempotency-Key' => uniqid('k', true)]);
        $this->assertTrue((bool) $answer->json('success'), 'the send was refused: ' . $answer->getContent());

        // the room's frames are an outbox row written with the money; the worker (held back by Queue::fake) publishes it after the commit
        $this->assertCount(1, $this->pendingFrameRowIds(), 'the commit left the row for the worker');
        $this->assertSame([], Queue::pushedJobs()[SendRoomDataJob::class] ?? [], 'nothing reached the room before the worker ran');
        $this->runTheFrameRows();

        $frames = [];
        foreach (Queue::pushedJobs()[SendRoomDataJob::class] ?? [] as $pushed) {
            $property = new \ReflectionProperty($pushed['job'], 'jsonFrames');
            foreach ($property->getValue($pushed['job']) as $json) {
                $content = json_decode($json, true)['messageContent'] ?? [];
                if (($content['message'] ?? null) === 'showGifts' && isset($content['frame_id'])) {
                    $frames[] = $content;
                }
            }
        }

        $this->assertCount(1, $frames, 'the room is handed the gift frame; logged: ' . json_encode($logged));
        $this->assertSame($answer->json('data.frame_id'), $frames[0]['frame_id'], 'it is the frame the sender waits for');
        $this->assertSame([], array_values(array_filter($logged, fn (string $line) => str_contains($line, 'in-room gift effect dispatch failed'))));
    }
}
