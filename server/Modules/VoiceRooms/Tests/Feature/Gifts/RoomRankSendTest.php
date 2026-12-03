<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Services\RoomGiftLedger;
use Modules\VoiceRooms\Gifts\Support\RoomRank;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Tests\TestCase;

/**
 * Room Rank through a real send: a gift sent the way the app sends it (POST /api/gifts/send behind the real middleware stack, committed for
 * real) moves the room's counter by what its ledger rows carry, the counter stays equal to the SUM of the ledger however many sends there are,
 * and the gift frame the room receives carries that very figure as `room_rank`.
 *
 * No DatabaseTransactions: the send commits for real (the event the counter listens to is dispatched after the commit).
 */
class RoomRankSendTest extends TestCase
{
    use GiftFrameOutboxRows;

    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\Gifts\Tests\Support\RequiresFeatures;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    private const PRICE = 500;

    /** @var array<string, mixed> */
    private array $calls = [];

    /** @var list<int> */
    private array $rooms = [];

    /** @var list<string> */
    private array $logged = [];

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

    /** @return array{0: User, 1: User, 2: Gift, 3: int} sender, receiver, gift, room */
    private function scene(): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 5000]);
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = User::factory()->create(['notification_id' => null, 'agency_id' => 0]);
        $gift = Gift::factory()->create([
            'name' => 'RANK-SEND-' . uniqid(), 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = $this->rooms[] = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'RANK-SEND-ROOM',
            'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$sender, $receiver, $gift, $room];
    }

    /** The `room_rank` of every gift frame the room was handed, in order. */
    private function framesRank(): array
    {
        $this->runTheFrameRows();
        $out = [];
        foreach (Queue::pushedJobs()[SendRoomDataJob::class] ?? [] as $pushed) {
            $property = new \ReflectionProperty($pushed['job'], 'jsonFrames');
            foreach ($property->getValue($pushed['job']) as $json) {
                $content = json_decode($json, true)['messageContent'] ?? [];
                if (($content['message'] ?? null) === 'showGifts' && isset($content['frame_id'])) {
                    $out[] = $content['room_rank'] ?? null;
                }
            }
        }

        return $out;
    }

    private function send(User $sender, User $receiver, Gift $gift, int $room, int $num): void
    {
        \Illuminate\Support\Facades\Log::listen(function ($m) { $this->logged[] = $m->level . ': ' . substr($m->message, 0, 160); });
        Sanctum::actingAs($sender);
        $answer = $this->postJson('/api/gifts/send', ['id' => $gift->id, 'num' => $num, 'toUid' => (string) $receiver->id, 'place_id' => $room], ['Idempotency-Key' => uniqid('k', true)]);
        $this->assertTrue((bool) $answer->json('success'), 'the send was refused: ' . $answer->getContent());
    }

    private function ledgerSum(int $room): float
    {
        [$from, $to] = RoomRank::window();

        return RoomGiftLedger::roomTotal($room, $from, $to);
    }

    public function test_a_real_send_moves_room_rank_to_what_the_ledger_holds_and_the_frame_carries_it(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();

        $this->send($sender, $receiver, $gift, $room, 2);
        $this->assertEquals(self::PRICE * 2, $this->ledgerSum($room));
        $this->assertSame(self::PRICE * 2, RoomRank::value($room), 'the counter is what the ledger holds');
        $this->assertSame([numToString(self::PRICE * 2)], $this->framesRank(), 'the frame carries the figure the send leaves; logged: ' . json_encode($this->logged));

        $this->send($sender, $receiver, $gift, $room, 3);
        $this->assertEquals(self::PRICE * 5, $this->ledgerSum($room));
        $this->assertSame(self::PRICE * 5, RoomRank::value($room), 'two sends: still the ledger');
        $this->assertSame([numToString(self::PRICE * 2), numToString(self::PRICE * 5)], $this->framesRank());
    }

    public function test_the_counter_is_the_ledger_even_when_it_was_lost_in_between_and_a_reconcile_writes_it_back(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        $this->send($sender, $receiver, $gift, $room, 1);

        Cache::flush(); // the cache lost the counter
        $this->assertSame(self::PRICE, RoomRank::value($room), 'rebuilt from the ledger');

        RoomRank::rebuild($room, 99999.0); // a counter that drifted
        RoomRank::reconcile();
        $this->assertSame(self::PRICE, RoomRank::value($room), 'the hourly reconcile writes it from the ledger');
    }
}
