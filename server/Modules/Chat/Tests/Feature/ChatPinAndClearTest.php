<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\PinLimit;
use Tests\TestCase;

final class ChatPinAndClearTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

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
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(PinLimit::PLACE, 'test_more');
        parent::tearDown();
    }

    private function chatWith(User $me, int $messages = 0): ChatRoom
    {
        $other = User::factory()->create(['is_logout' => 0]);
        $conversation = ChatRoom::create(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends']);
        for ($seq = 1; $seq <= $messages; $seq++) {
            $id = DB::table('chat_messages')->insertGetId([
                'chat_room_id' => $conversation->id, 'user_id' => $other->id, 'message' => "m{$seq}", 'server_seq' => $seq,
                'kind' => 'user', 'type' => 'message', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $conversation->update(['last_seq' => $seq, 'last_message_id' => $id, 'last_message_at' => now()]);
        }

        return $conversation->fresh();
    }

    private function listed(int $chatId): array
    {
        $rows = $this->getJson('api/v1/sync/rooms')->assertOk()->json('data');

        return collect($rows)->firstWhere('room_id', $chatId) ?? [];
    }

    public function test_three_chats_can_be_pinned_and_the_fourth_is_refused_with_a_sentence(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($me);
        $conversations = array_map(fn () => $this->chatWith($me, 1), range(1, 4));

        foreach (array_slice($conversations, 0, 3) as $conversation) {
            $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertOk();
        }
        $this->postJson("api/Chat-room/{$conversations[3]->id}/pin", ['pinned' => true], ['X-localization' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'يمكنك تثبيت 3 محادثات كحد أقصى');

        $this->assertNotNull($this->listed($conversations[0]->id)['pinned_at']);
        $this->assertNull($this->listed($conversations[3]->id)['pinned_at']);

        $this->postJson("api/Chat-room/{$conversations[0]->id}/pin", ['pinned' => false])->assertOk();
        $this->postJson("api/Chat-room/{$conversations[3]->id}/pin", ['pinned' => true])->assertOk();
        $this->assertNull($this->listed($conversations[0]->id)['pinned_at']);
    }

    public function test_pinning_the_same_chat_again_keeps_its_first_time_and_does_not_use_a_second_place(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($me);
        $conversation = $this->chatWith($me);

        $first = $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertOk()->json('data.pinned_at');
        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertOk()->assertJsonPath('data.pinned_at', $first);
        $this->assertSame(1, DB::table('chat_room_members')->where('user_id', $me->id)->whereNotNull('pinned_at')->count());
    }

    public function test_the_limit_is_the_panel_setting_and_a_feature_can_raise_it_for_its_own_people(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $plain = User::factory()->create(['is_logout' => 0]);
        DB::table('configs')->updateOrInsert(['name' => PinLimit::KEY], ['value' => '2']);
        Cache::forget(PinLimit::KEY);
        PanelSlots::register(PinLimit::PLACE, 'test_more', 'chat', ['limit' => fn (User $user): int => $user->id === $me->id ? 5 : 0]);

        $this->assertSame(5, PinLimit::for($me));
        $this->assertSame(2, PinLimit::for($plain));

        Sanctum::actingAs($me);
        foreach (range(1, 5) as $ignored) {
            $this->postJson('api/Chat-room/' . $this->chatWith($me)->id . '/pin', ['pinned' => true])->assertOk();
        }
        $this->postJson('api/Chat-room/' . $this->chatWith($me)->id . '/pin', ['pinned' => true])->assertStatus(422);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function memberKinds(): array
    {
        return ['a group' => ['group'], 'a channel' => ['channel']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('memberKinds')]
    public function test_a_member_pins_a_group_or_a_channel_the_same_way_as_a_chat_and_a_left_member_cannot(string $type): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $gone = User::factory()->create(['is_logout' => 0]);
        $conversation = ChatRoom::create(['type' => $type]);
        foreach ([[$me, 'active'], [$gone, 'left']] as [$user, $status]) {
            DB::table('chat_room_members')->insert(['chat_room_id' => $conversation->id, 'user_id' => $user->id, 'status' => $status, 'last_read_seq' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        Sanctum::actingAs($gone);
        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertStatus(403);

        Sanctum::actingAs($me);
        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertOk();
        $this->assertNotNull(DB::table('chat_room_members')->where('chat_room_id', $conversation->id)->where('user_id', $me->id)->value('pinned_at'));

        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => false])->assertOk();
        $this->assertNull(DB::table('chat_room_members')->where('chat_room_id', $conversation->id)->where('user_id', $me->id)->value('pinned_at'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function creatorWhoIsNoLongerIn(): array
    {
        return [
            'group creator who left' => ['group', 'left'],
            'group creator who was banned' => ['group', 'banned'],
            'channel creator who left' => ['channel', 'left'],
            'channel creator who was banned' => ['channel', 'banned'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('creatorWhoIsNoLongerIn')]
    public function test_the_creator_of_a_group_or_a_channel_who_left_or_was_banned_cannot_pin_it(string $type, string $status): void
    {
        $creator = User::factory()->create(['is_logout' => 0]);
        $conversation = ChatRoom::create(['type' => $type, 'user_id' => $creator->id]);
        DB::table('chat_room_members')->insert(['chat_room_id' => $conversation->id, 'user_id' => $creator->id, 'status' => $status, 'last_read_seq' => 0, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($creator);
        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertStatus(403);
        $this->assertNull(DB::table('chat_room_members')->where('chat_room_id', $conversation->id)->where('user_id', $creator->id)->value('pinned_at'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('memberKinds')]
    public function test_a_muted_member_pins_a_group_or_a_channel(string $type): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $conversation = ChatRoom::create(['type' => $type]);
        DB::table('chat_room_members')->insert(['chat_room_id' => $conversation->id, 'user_id' => $me->id, 'status' => 'muted', 'last_read_seq' => 0, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($me);
        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertOk();
        $this->assertNotNull(DB::table('chat_room_members')->where('chat_room_id', $conversation->id)->where('user_id', $me->id)->value('pinned_at'));
    }

    public function test_someone_outside_the_chat_cannot_pin_or_clear_it(): void
    {
        $owner = User::factory()->create(['is_logout' => 0]);
        $conversation = $this->chatWith($owner, 1);
        Sanctum::actingAs(User::factory()->create(['is_logout' => 0]));

        $this->postJson("api/Chat-room/{$conversation->id}/pin", ['pinned' => true])->assertStatus(403);
        $this->postJson("api/Chat-room/{$conversation->id}/clear")->assertStatus(403);
    }

    public function test_clearing_hides_the_history_for_me_only_and_keeps_the_row(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $conversation = $this->chatWith($me, 3);
        $peerId = (int) $conversation->user_id2;
        Sanctum::actingAs($me);

        $this->postJson("api/Chat-room/{$conversation->id}/clear")->assertOk()->assertJsonPath('data.cleared_seq', 3);

        $row = $this->listed($conversation->id);
        $this->assertSame($conversation->id, $row['room_id'], 'the row stays in my list');
        $this->assertNull($row['last_message']);
        $this->assertSame(0, $row['unread_count']);
        $this->assertSame(3, $row['cleared_seq']);
        $this->assertSame([], $this->getJson("api/v1/rooms/{$conversation->id}/messages")->assertOk()->json('data'));

        Sanctum::actingAs(User::find($peerId));
        $this->assertCount(3, $this->getJson("api/v1/rooms/{$conversation->id}/messages")->assertOk()->json('data'));
    }

    public function test_a_message_after_the_clear_shows_and_the_cleared_ones_stay_hidden(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $conversation = $this->chatWith($me, 2);
        Sanctum::actingAs($me);
        $this->postJson("api/Chat-room/{$conversation->id}/clear")->assertOk();

        DB::table('chat_messages')->insert([
            'chat_room_id' => $conversation->id, 'user_id' => $conversation->user_id2, 'message' => 'after', 'server_seq' => 3,
            'kind' => 'user', 'type' => 'message', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversation->update(['last_seq' => 3]);

        $bodies = array_column($this->getJson("api/v1/rooms/{$conversation->id}/messages")->assertOk()->json('data'), 'message');
        $this->assertSame(['after'], $bodies);
    }
}
