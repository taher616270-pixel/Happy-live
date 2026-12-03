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
 * The sender draws its own gift at the tap, under the Idempotency-Key of the send. The frame of that same send, and the answer, carry the key
 * back as `client_nonce`, so the sender does not draw it a second time. A header that is not a plain key is not echoed.
 */
class GiftFrameCarriesTheSendKeyTest extends TestCase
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

    private function sendWith(string $key): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 5000]);
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = User::factory()->create(['notification_id' => null, 'agency_id' => 0]);
        $gift = Gift::factory()->create([
            'name' => 'NONCE-' . uniqid(), 'price' => 500, 'type' => 1, 'vip_level' => 0,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = $this->rooms[] = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'NONCE-ROOM',
            'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($sender);
        $answer = $this->postJson('/api/gifts/send', ['id' => $gift->id, 'num' => 1, 'toUid' => (string) $receiver->id, 'place_id' => $room], ['Idempotency-Key' => $key]);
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
        $this->assertCount(1, $frames);

        return [$answer, $frames[0]];
    }

    public function test_the_frame_and_the_answer_carry_the_key_of_the_send(): void
    {
        $key = 'k-' . bin2hex(random_bytes(8));

        [$answer, $frame] = $this->sendWith($key);

        $this->assertSame($key, $frame['client_nonce'], 'the frame says which send it is');
        $this->assertSame($key, $answer->json('data.client_nonce'), 'and so does the answer');
    }

    public function test_a_header_that_is_not_a_plain_key_is_not_echoed(): void
    {
        [$answer, $frame] = $this->sendWith('not a key <script>' . str_repeat('x', 80));

        $this->assertNull($frame['client_nonce']);
        $this->assertNull($answer->json('data.client_nonce'));
    }
}
