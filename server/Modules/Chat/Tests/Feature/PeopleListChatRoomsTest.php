<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The people lists of the profile (following, followers, friends, friend search) show the room with each person and its unread count:
 * the chat adds them itself (owner 2026-11-02); the profile names none of it and, without the chat, its lists are the same without those keys.
 */
final class PeopleListChatRoomsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use OpensChatSwitches;

    private function chatSwitch(bool $on): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'chat'], ['name' => 'chat', 'name_ar' => 'chat', 'status' => $on ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_chat');
        \App\Support\FeatureSwitch::flush();
    }

    /** @return array{0: User, 1: User, 2: ChatRoom} */
    private function conversation(): array
    {
        $me = $this->appUser();
        $other = $this->appUser();
        $room = ChatRoom::query()->create(['user_id' => $other->id, 'user_id2' => $me->id, 'type' => 'guest']);
        foreach (['sended', 'sended', 'seen'] as $i => $status) {
            ChatMessage::query()->create(['chat_room_id' => $room->id, 'user_id' => $other->id, 'message' => "m$i", 'type' => 'text', 'status' => $status]);
        }
        ChatMessage::query()->create(['chat_room_id' => $room->id, 'user_id' => $me->id, 'message' => 'mine', 'type' => 'text', 'status' => 'sended']);

        return [$me, $other, $room];
    }

    private function listItem(User $me, User $other, string $screen): array
    {
        $with = UserInfoSections::relationsFor($screen, ['profile:id,user_id,avatar'], ['user_id' => $me->id]);

        return UserPayload::extras($other, 'relations_list_item', User::with($with)->findOrFail($other->id));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches('chat');
        \App\Support\FeatureSwitch::flush();
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_chat');
        \App\Support\FeatureSwitch::flush();
        parent::tearDown();
    }

    public function test_the_room_and_its_unread_count_ride_on_both_people_lists(): void
    {
        [$me, $other, $room] = $this->conversation();
        $this->actingAs($me);

        foreach (['relations_list', 'friend_search'] as $screen) {
            $this->assertSame(['chat_id' => $room->id, 'unread_messages_count' => 2], $this->listItem($me, $other, $screen), $screen);
        }
    }

    public function test_a_person_without_a_room_gets_no_room_and_zero_unread(): void
    {
        [$me] = $this->conversation();
        $stranger = $this->appUser();
        $this->actingAs($me);

        $this->assertSame(['chat_id' => null, 'unread_messages_count' => 0], $this->listItem($me, $stranger, 'relations_list'));
    }

    public function test_the_list_of_someone_else_never_carries_my_rooms(): void
    {
        [$me, $other] = $this->conversation();
        $visitor = $this->appUser();
        $this->actingAs($visitor);

        $with = UserInfoSections::relationsFor('relations_list', ['profile:id,user_id,avatar'], ['user_id' => $me->id]);

        $this->assertArrayNotHasKey('chatRoomsAsUser', $with);
        $this->assertArrayNotHasKey('chatRoomsAsUser2', $with);
    }

    public function test_the_profile_lists_stand_without_the_chat(): void
    {
        [$me, $other] = $this->conversation();
        $this->actingAs($me);
        $this->chatSwitch(false);

        $with = UserInfoSections::relationsFor('relations_list', ['profile:id,user_id,avatar'], ['user_id' => $me->id]);

        $this->assertSame(['profile:id,user_id,avatar'], $with);
        $this->assertSame([], UserPayload::extras($other, 'relations_list_item', $other));
        User::with($with)->findOrFail($other->id);
    }
}
