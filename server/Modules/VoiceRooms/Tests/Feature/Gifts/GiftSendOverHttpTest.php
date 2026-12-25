<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * One gift sent the way the app sends it - POST /api/gifts/send behind the real middleware stack - and read back every way a reader
 * sees it: the sender's coins went down, the receiver's lifetime diamonds went up, the log row says who sent what to whom, the
 * supporters card lists the sender, the ledger answers the sender's total. The same send is then made with the agencies' four
 * diamonds.* calls gone: the gift must pass (the diamonds are theirs to credit, the gift is not).
 *
 * No DatabaseTransactions: the send commits for real (its after-commit work only runs on a real commit); the trait puts back what it wrote.
 */
#[Group('needs:VoiceRooms')]
#[Group('needs:Levels')]
class GiftSendOverHttpTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    private const PRICE = 500;

    /** @var array<string, mixed> */
    private array $calls = [];

    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('VoiceRooms', 'Levels');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The send commits for real: it needs a real DB connection.');
        }

        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        parent::tearDown();
    }

    /** @return array{0: User, 1: User, 2: Gift, 3: int} sender, receiver, gift, room */
    private function scene(): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 2000]);
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = User::factory()->create(['notification_id' => null]);
        $gift = Gift::factory()->create([
            'name' => 'HTTP-SEND-' . uniqid(), 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = $this->rooms[] = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'HTTP-SEND-ROOM',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$sender, $receiver, $gift, $room];
    }

    private function sendAndReadBack(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        $before = (int) DB::table('users')->where('id', $receiver->id)->value('total_diamond_received');

        Sanctum::actingAs($sender);
        $answer = $this->postJson('/api/gifts/send', ['id' => $gift->id, 'num' => 2, 'toUid' => (string) $receiver->id, 'place_id' => $room], ['Idempotency-Key' => uniqid('k', true)]);

        $this->assertTrue((bool) $answer->json('success'), 'the send was refused: ' . $answer->getContent());

        $total = self::PRICE * 2;
        $this->assertSame(2000 - $total, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'the sender pays price x number');
        $this->assertSame($total, (int) DB::table('users')->where('id', $sender->id)->value('total_diamond_send'));
        $this->assertSame($before + $total, (int) DB::table('users')->where('id', $receiver->id)->value('total_diamond_received'), 'the receiver is credited what the sender paid');

        $log = DB::table('gift_logs')->where('sender_id', $sender->id)->first();
        $this->assertNotNull($log, 'the send leaves its log row');
        $this->assertSame($receiver->id, (int) $log->receiver_id);
        $this->assertSame($gift->id, (int) $log->giftId);

        $card = $this->getJson('/api/get-users-support?user_id=' . $receiver->id);
        $this->assertSame($sender->id, $card->json('data.top.0.id'), 'the supporters card lists the sender: ' . $card->getContent());

        $this->assertSame($total, (int) FeatureCalls::call('gift_ledger.sent_total', 0, $sender->id), 'the ledger answers what the sender sent');
        $this->assertSame($total, (int) FeatureCalls::call('gift_ledger.received_total', 0, $receiver->id));
    }

    public function test_a_room_gift_sent_over_http_is_paid_credited_logged_and_readable(): void
    {
        $this->sendAndReadBack();
    }

    public function test_the_same_gift_passes_when_the_agencies_diamond_calls_are_not_there(): void
    {
        $calls = $this->calls;
        foreach (array_keys($calls) as $name) {
            if (str_starts_with((string) $name, 'diamonds.')) {
                unset($calls[$name]);
            }
        }
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $calls);
        $this->assertFalse(FeatureCalls::has('diamonds.credit_gift'), 'the agencies answer is really gone');

        $this->sendAndReadBack();
    }
}
