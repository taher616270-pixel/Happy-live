<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

final class ChatRequestsAreCheckedTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    private User $me;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        $this->me = User::factory()->create(['is_logout' => 0]);
        $this->other = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($this->me);
    }

    public function test_ensure_opens_one_room_with_oneself_like_whatsapp(): void
    {
        $this->postJson('api/Chat-room/ensure', ['user_id' => $this->me->id])->assertOk();
        $this->postJson('api/Chat-room/ensure', ['user_id' => $this->me->id])->assertOk();

        $this->assertSame(1, ChatRoom::where('user_id', $this->me->id)->where('user_id2', $this->me->id)->count());
    }

    public function test_ensure_with_another_person_still_answers_the_room(): void
    {
        $this->postJson('api/Chat-room/ensure', ['user_id' => $this->other->id])->assertOk()->assertJsonStructure(['data' => ['chat_room_id']]);
    }

    public function test_a_message_longer_than_the_limit_by_letters_or_by_bytes_is_refused_and_not_stored(): void
    {
        $before = ChatMessage::count();

        foreach ([str_repeat('a', 20001), str_repeat('😀', 16384)] as $long) {
            $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => $long])->assertStatus(422)->assertJsonPath('fields.message.0', __('A message is too long. The most is :max characters, and emoji take more room than letters', ['max' => 20000]));
        }
        $this->assertSame($before, ChatMessage::count(), 'the second one is 16384 letters and 65536 bytes: the room of a text column is passed');

        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => str_repeat('a', 20000)])->assertOk();
        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => str_repeat('😀', 16383)])->assertOk();
    }

    public function test_a_shared_text_longer_than_the_limit_by_letters_or_by_bytes_is_refused_and_sent_to_nobody(): void
    {
        $before = ChatMessage::count();

        foreach ([str_repeat('a', 20001), str_repeat('😀', 16384)] as $long) {
            $this->postJson('api/invite-room', ['type' => 'one', 'users' => (string) $this->other->id, 'message' => $long])
                ->assertStatus(422)
                ->assertJsonPath('fields.message.0', __('A message is too long. The most is :max characters, and emoji take more room than letters', ['max' => 20000]));
        }
        $this->assertSame($before, ChatMessage::count(), 'nobody was sent a text that a message cannot hold');

        $this->postJson('api/invite-room', ['type' => 'one', 'users' => (string) $this->other->id, 'message' => str_repeat('a', 20000)])->assertOk();
        $this->assertSame($before + 1, ChatMessage::count(), 'the longest text a message holds is sent');
    }

    public function test_an_empty_message_is_refused_and_not_stored(): void
    {
        $before = ChatMessage::count();

        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => '   '])->assertStatus(422)->assertJsonPath('fields.message.0', 'A message cannot be empty');
        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id])->assertStatus(422);

        $this->assertSame($before, ChatMessage::count());
    }

    public function test_a_message_to_oneself_is_stored_seen_and_beyond_the_stranger_cap(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('api/Chat-Message', ['user_id' => $this->me->id, 'message' => "note $i"])->assertOk();
        }

        $room = ChatRoom::where('user_id', $this->me->id)->where('user_id2', $this->me->id)->firstOrFail();
        $this->assertSame('friends', $room->type);
        $this->assertSame(5, ChatMessage::where('chat_room_id', $room->id)->where('status', 'seen')->count());
        $this->assertSame(5, (int) \Modules\Chat\Entities\ChatRoomMember::where('chat_room_id', $room->id)->where('user_id', $this->me->id)->value('last_read_seq'));
    }

    public function test_a_message_to_oneself_sends_no_push_but_one_to_another_person_does(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\DB::table('users')->whereIn('id', [$this->me->id, $this->other->id])->update(['notification_id' => 'device-token', 'is_logout' => 0, 'current_room_chat' => null]);

        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => 'hello you'])->assertOk();
        \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Chat\Jobs\SendChatNotification::class, 1);

        $this->postJson('api/Chat-Message', ['user_id' => $this->me->id, 'message' => 'note to me'])->assertOk();
        \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Chat\Jobs\SendChatNotification::class, 1);
    }

    public function test_a_room_with_oneself_is_made_friends_and_a_room_with_a_stranger_is_guest(): void
    {
        $this->postJson('api/Chat-room/ensure', ['user_id' => $this->me->id])->assertOk();
        $this->postJson('api/Chat-room/ensure', ['user_id' => $this->other->id])->assertOk();

        $this->assertSame('friends', ChatRoom::where('user_id', $this->me->id)->where('user_id2', $this->me->id)->value('type'));
        $this->assertSame('guest', ChatRoom::betweenOrCreate((int) $this->me->id, (int) $this->other->id)->type);
    }

    public function test_a_stranger_is_stopped_after_the_cap_and_oneself_never_is(): void
    {
        foreach (range(1, \Modules\Chat\Support\StrangerMessageCap::max() + 3) as $i) {
            $this->postJson('api/Chat-Message', ['user_id' => $this->me->id, 'message' => "me $i"])->assertOk();
        }

        $last = null;
        foreach (range(1, \Modules\Chat\Support\StrangerMessageCap::max() + 1) as $i) {
            $last = $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => "you $i"]);
        }
        $last->assertStatus(429);
    }

    public function test_the_refusals_speak_arabic_to_an_arabic_reader(): void
    {
        \App\Models\Language::updateOrCreate(['code' => 'ar'], ['name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'is_enabled' => true]);
        \App\Models\Language::flushRegistry();

        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id], ['X-localization' => 'ar'])
            ->assertStatus(422)->assertJsonPath('fields.message.0', 'لا يمكن إرسال رسالة فارغة');
    }

    public function test_a_message_with_words_is_still_stored(): void
    {
        $this->postJson('api/Chat-Message', ['user_id' => $this->other->id, 'message' => 'مرحبا'])->assertOk();

        $this->assertSame(1, ChatMessage::where('user_id', $this->me->id)->where('message', 'مرحبا')->count());
    }

    public function test_close_chat_answers_json(): void
    {
        $this->getJson('api/close-chat')->assertOk()->assertJsonPath('success', true);
        $this->postJson('api/close-chat')->assertOk()->assertJsonPath('success', true);
    }
}
