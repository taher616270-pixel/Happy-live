<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Gifts\Entities\Gift;
use Tests\TestCase;

/**
 * A gift sent in a one-to-one conversation (POST gifts/v2/send, place=chat, place_id=the conversation): paid by the sender, shown to both
 * as a card message of type `gift`, refused for anybody who is not in the conversation, for a receiver that is not the other person and for a
 * blocked pair, with nothing charged and no card in each refusal.
 */
class ChatGiftPlaceTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, mixed> the feature calls as the boot registered them */
    private array $callsBefore = [];

    /** @var array<string, bool> by test: were the feature calls back as the boot made them once its tearDown had run */
    private static array $restored = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->callsBefore = $this->featureCalls();
        $this->beforeApplicationDestroyed(function () {
            self::$restored[$this->name()] = $this->featureCalls() === $this->callsBefore;
        });
        if (DB::connection()->getDriverName() !== 'mysql' || ! \Nwidart\Modules\Facades\Module::isEnabled('Gifts')) {
            $this->markTestSkipped('needs the MySQL schema and the gifts installed');
        }
        Cache::flush();
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $property->setValue(null, $this->callsBefore);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function featureCalls(): array
    {
        return (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->getValue();
    }

    private function user(int $coins = 9500): User
    {
        return User::factory()->create(['coin_balance' => $coins, 'uid' => (string) random_int(10000000, 99999999)]);
    }

    private function gift(): Gift
    {
        return Gift::factory()->create(['name' => 'QA-CHAT-' . uniqid(), 'price' => 500, 'type' => 1, 'vip_level' => 0, 'enable' => 1, 'img' => 'files/g.png', 'show_img' => 'files/g.svga', 'image_type' => 'svga']);
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function send(User $as, array $body)
    {
        Sanctum::actingAs($as);

        return $this->withHeaders(['X-localization' => 'en', 'Idempotency-Key' => uniqid('k', true)])->postJson('/api/gifts/v2/send', $body);
    }

    private function cards(ChatRoom $conversation): int
    {
        return ChatMessage::query()->where('chat_room_id', $conversation->id)->where('type', 'gift')->count();
    }

    /** @return array{0: User, 1: User, 2: ChatRoom} */
    private function pair(): array
    {
        $a = $this->user();
        $b = $this->user();

        return [$a, $b, ChatRoom::betweenOrCreate($a->id, $b->id)];
    }

    public function test_a_gift_in_the_conversation_is_paid_and_arrives_as_a_card_message(): void
    {
        [$a, $b, $conversation] = $this->pair();
        $gift = $this->gift();

        $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $gift->id, 'toUid' => $b->id, 'num' => 2])->assertOk();

        $this->assertSame(9500 - 1000, $this->coins($a));
        $card = ChatMessage::query()->where('chat_room_id', $conversation->id)->where('type', 'gift')->firstOrFail();
        $this->assertSame($a->id, (int) $card->user_id);
        $body = json_decode((string) $card->message, true);
        $this->assertSame([$gift->id, 2, 500], [$body['gift_id'], $body['num'], $body['price']]);
        $this->assertNotNull($card->server_seq, 'the card takes its place in the conversation order like any message');
        $this->assertSame($card->id, (int) ChatRoom::find($conversation->id)->last_message_id);
    }

    public function test_the_other_person_can_send_back(): void
    {
        [$a, $b, $conversation] = $this->pair();

        $this->send($b, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $a->id, 'num' => 1])->assertOk();

        $this->assertSame(9500 - 500, $this->coins($b));
        $this->assertSame(1, $this->cards($conversation));
    }

    public function test_somebody_outside_the_conversation_cannot_send_in_it(): void
    {
        [$a, $b, $conversation] = $this->pair();
        $stranger = $this->user();

        $this->send($stranger, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $b->id, 'num' => 1])->assertStatus(404);
        $this->send($stranger, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $a->id, 'num' => 1])->assertStatus(404);

        $this->assertSame(9500, $this->coins($stranger));
        $this->assertSame(0, $this->cards($conversation));
    }

    public function test_the_receiver_must_be_the_other_person_of_that_conversation(): void
    {
        [$a, , $conversation] = $this->pair();
        $third = $this->user();

        $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $third->id, 'num' => 1])->assertStatus(404);

        $this->assertSame(9500, $this->coins($a));
        $this->assertSame(0, $this->cards($conversation));
        $this->assertSame(9500, $this->coins($third));
    }

    public function test_a_conversation_that_does_not_exist_is_404(): void
    {
        [$a, $b] = $this->pair();

        $this->send($a, ['place' => 'chat', 'place_id' => 987654321, 'id' => $this->gift()->id, 'toUid' => $b->id, 'num' => 1])->assertStatus(404);

        $this->assertSame(9500, $this->coins($a));
    }

    public function test_a_blocked_pair_cannot_send_gifts_either_way(): void
    {
        [$a, $b, $conversation] = $this->pair();
        \App\Support\FeatureCalls::register('profile.is_blocked', 'profile', fn (int $x, int $y): bool => true);

        $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $b->id, 'num' => 1])->assertStatus(404);
        $this->send($b, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $a->id, 'num' => 1])->assertStatus(404);

        $this->assertSame(9500, $this->coins($a));
        $this->assertSame(0, $this->cards($conversation));
    }

    public function test_a_block_in_only_one_direction_still_refuses_the_gift_for_the_one_who_sends(): void
    {
        [$a, $b, $conversation] = $this->pair();
        $gift = $this->gift();

        foreach ([[$a->id, $b->id], [$b->id, $a->id]] as [$x, $y]) {
            \App\Support\FeatureCalls::register('profile.is_blocked', 'profile', fn (int $p, int $q): bool => $p === $x && $q === $y);
            $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $gift->id, 'toUid' => $b->id, 'num' => 1])->assertStatus(404);
        }

        $this->assertSame(9500, $this->coins($a));
        $this->assertSame(0, $this->cards($conversation));
    }

    /** @depends test_a_blocked_pair_cannot_send_gifts_either_way */
    public function test_the_block_registration_of_a_test_does_not_outlive_it(): void
    {
        $this->assertTrue(self::$restored['test_a_blocked_pair_cannot_send_gifts_either_way'] ?? false, 'profile.is_blocked was registered by the test before and nothing took it back');
    }

    public function test_a_card_that_cannot_be_written_rolls_the_whole_payment_back(): void
    {
        [$a, $b, $conversation] = $this->pair();
        $gift = $this->gift();
        $inbox = \Mockery::mock(\Modules\Chat\Http\Services\ChatInboxService::class)->makePartial();
        $inbox->shouldReceive('sendCard')->once()->andReturn(null);
        $this->app->instance(\Modules\Chat\Contracts\ChatInbox::class, $inbox);
        $row = fn (User $u) => (array) DB::table('users')->where('id', $u->id)->first();
        $before = [$row($a), $row($b)];
        $coinLogs = DB::table('user_coin_logs')->where('user_id', $a->id)->count();

        $res = $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $gift->id, 'toUid' => $b->id, 'num' => 3]);

        $res->assertStatus(500);
        $this->assertSame($before, [$row($a), $row($b)], 'neither the sender nor the receiver changed');
        $this->assertSame($coinLogs, DB::table('user_coin_logs')->where('user_id', $a->id)->count(), 'no coin log row for a payment that was undone');
        $this->assertSame(0, DB::table('gift_logs')->where('giftId', $gift->id)->count());
        $this->assertSame(0, $this->cards($conversation));
    }

    public function test_a_gift_card_cannot_be_deleted_for_everyone_because_it_is_the_record_of_a_payment(): void
    {
        [$a, $b, $conversation] = $this->pair();
        $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $b->id, 'num' => 1])->assertOk();
        $card = ChatMessage::query()->where('chat_room_id', $conversation->id)->where('type', 'gift')->firstOrFail();
        $text = ChatMessage::create(['chat_room_id' => $conversation->id, 'user_id' => $a->id, 'type' => 'text', 'message' => 'hello']);

        // the realtime gate (it answers 503 on a server without Pusher keys) is not what is under test
        $this->withoutMiddleware(\Modules\Chat\Http\Middleware\EnsureChatRealtime::class);
        Sanctum::actingAs($a);
        $this->postJson('api/delete-Chat-Message', ['id' => [$card->id]])->assertStatus(422);
        // a card in the list refuses the whole list: the text before it is not deleted either
        $this->postJson('api/delete-Chat-Message', ['id' => [$text->id, $card->id]])->assertStatus(422);

        $this->assertNull(ChatMessage::find($card->id)->user_1_deleted);
        $this->assertNull(ChatMessage::find($card->id)->user_2_deleted);
        $this->assertNull(ChatMessage::find($text->id)->user_1_deleted);
        $this->assertNull(ChatMessage::find($text->id)->user_2_deleted);

        // the same route still deletes a plain message
        $this->postJson('api/delete-Chat-Message', ['id' => [$text->id]])->assertOk();
        $this->assertNotNull(ChatMessage::find($text->id)->user_1_deleted);
    }

    public function test_a_failed_payment_leaves_no_card(): void
    {
        [$a, $b, $conversation] = $this->pair();
        DB::table('users')->where('id', $a->id)->update(['coin_balance' => 100]);

        $res = $this->send($a, ['place' => 'chat', 'place_id' => $conversation->id, 'id' => $this->gift()->id, 'toUid' => $b->id, 'num' => 1]);

        $this->assertNotSame(200, $res->getStatusCode());
        $this->assertSame(100, $this->coins($a));
        $this->assertSame(0, $this->cards($conversation));
    }
    public function test_a_client_cannot_post_a_gift_card_itself(): void
    {
        $this->assertNotContains('gift', \Modules\Chat\Support\MessageTypes::accepted(), 'a type the send validation accepts is one any client can post');
        $this->assertNotContains('gift', \Modules\Chat\Support\MessageTypes::CORE);
    }
}
