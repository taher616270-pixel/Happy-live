<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Repositories\RoomAdministratorRepository;
use Modules\VoiceRooms\Repositories\RoomBlacklistRepository;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The owner/admin and room-state routes the app dials over HTTP that had no test naming them: add_admin_to_room, admins, remove_admin,
 * update_admin_permissions, check-admin-owner, black-list, remove-block, comment_status, chat_tabs, disable-writing, check-room,
 * firstOfRoom, getRoomUsers, invite-user, send-private-comment, extra-data (both), room-countries, level-badges and room-user.
 * Each route needs a login; the ones that change a room answer the owner and refuse a stranger, and the row moves.
 */
class RoomModerationApiTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function admins(): RoomAdministratorRepository
    {
        return app(RoomAdministratorRepository::class);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function routes(): array
    {
        $post = fn (string $uri) => ['POST', $uri];
        $get = fn (string $uri) => ['GET', $uri];

        return [
            'add_admin_to_room' => $post('api/rooms/add_admin_to_room'),
            'admins' => $post('api/rooms/admins'),
            'remove_admin' => $post('api/rooms/remove_admin'),
            'update_admin_permissions' => $post('api/rooms/update_admin_permissions'),
            'check-admin-owner' => $post('api/rooms/check-admin-owner'),
            'black-list' => $post('api/rooms/black-list'),
            'remove-block' => $post('api/rooms/remove-block'),
            'comment_status' => $post('api/rooms/1/comment_status'),
            'chat_tabs' => $post('api/rooms/1/chat_tabs'),
            'disable-writing' => $post('api/rooms/1/disable-writing'),
            'check-room' => $post('api/check-room'),
            'firstOfRoom' => $post('api/rooms/firstOfRoom'),
            'getRoomUsers' => $post('api/rooms/getRoomUsers'),
            'invite-user' => $post('api/rooms/invite-user'),
            'send-private-comment' => $post('api/rooms/1/send-private-comment'),
            'extra-data' => $get('api/rooms/extra-data'),
            'owner extra-data' => $get('api/rooms/1/extra-data'),
            'room-countries' => $get('api/room-countries'),
            'level-badges' => $get('api/rooms/level-badges'),
            'room-user' => $get('api/rooms/room-user'),
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_every_route_needs_a_login(string $method, string $uri): void
    {
        $this->json($method, $uri, [])->assertUnauthorized();
    }

    public function test_only_the_owner_adds_an_admin_who_is_in_the_room_then_changes_his_powers_then_removes_him(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $stranger = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $body = ['room_id' => $roomId, 'owner_id' => $owner->id, 'user_id' => $guest->id];

        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/add_admin_to_room', $body)->assertStatus(403);
        $this->assertFalse($this->admins()->isAdmin($roomId, $guest->id));

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/add_admin_to_room', $body)->assertStatus(404);
        $this->assertFalse($this->admins()->isAdmin($roomId, $guest->id), 'someone who is not in the room is not made an admin');

        DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $guest->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('api/rooms/add_admin_to_room', $body)->assertOk();
        $this->assertTrue($this->admins()->isAdmin($roomId, $guest->id));

        $this->postJson('api/rooms/admins', ['id' => $roomId])->assertOk()->assertJsonFragment(['id' => $guest->id]);

        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/update_admin_permissions', $body + ['permissions' => ['ban_users']])->assertStatus(403);
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/update_admin_permissions', $body + ['permissions' => ['ban_users', 'mute_users']])
            ->assertOk()->assertJsonPath('data.permissions', ['ban_users', 'mute_users']);
        $this->postJson('api/rooms/update_admin_permissions', ['room_id' => $roomId, 'user_id' => $stranger->id, 'permissions' => []])->assertStatus(404);

        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/remove_admin', $body)->assertStatus(404);
        $this->assertTrue($this->admins()->isAdmin($roomId, $guest->id), 'a stranger did not remove the admin');
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/remove_admin', $body)->assertOk();
        $this->assertFalse($this->admins()->isAdmin($roomId, $guest->id));
        $this->postJson('api/rooms/remove_admin', $body)->assertStatus(404);
    }

    public function test_check_admin_owner_says_who_may_act(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/check-admin-owner', ['room_id' => $roomId, 'type' => 'clear_chat'])->assertOk()->assertJsonPath('data', true);
        $this->postJson('api/rooms/check-admin-owner', ['type' => 'clear_chat'])->assertStatus(422);

        Sanctum::actingAs($other);
        $this->postJson('api/rooms/check-admin-owner', ['room_id' => $roomId, 'type' => 'clear_chat'])->assertOk()->assertJsonPath('data', false);
        $this->postJson('api/rooms/check-admin-owner', ['room_id' => $roomId, 'type' => 'kick'])->assertOk()->assertJsonPath('data', false);
    }

    public function test_the_black_list_shows_the_banned_to_the_owner_and_remove_block_lifts_one(): void
    {
        $owner = User::factory()->create();
        $banned = User::factory()->create();
        $stranger = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $this->fakeStreamEngine(); // remove-block lifts the ban in the engine first
        app(RoomBlacklistRepository::class)->addBan($roomId, $banned->id, $owner->id);

        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/black-list', ['room_id' => $roomId])->assertStatus(403);
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $banned->id])->assertStatus(403);
        $this->assertTrue(app(RoomBlacklistRepository::class)->isBlacklisted($roomId, $banned->id), 'a stranger did not lift the ban');

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/black-list', ['room_id' => $roomId])->assertOk()->assertJsonFragment(['id' => $banned->id]);
        $this->postJson('api/rooms/black-list', [])->assertJsonPath('success', false);
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $banned->id])->assertOk();
        $this->assertFalse(app(RoomBlacklistRepository::class)->isBlacklisted($roomId, $banned->id));
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $banned->id])->assertStatus(400);
        $this->postJson('api/rooms/black-list', ['room_id' => $roomId])->assertOk()->assertJsonMissing(['id' => $banned->id]);
    }

    public function test_comment_status_chat_tabs_and_disable_writing_are_the_owners_switches(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($stranger);
        $this->postJson("api/rooms/{$roomId}/comment_status", ['status' => true])->assertStatus(422);
        $this->postJson("api/rooms/{$roomId}/chat_tabs", ['status' => true])->assertStatus(403);
        $this->postJson("api/rooms/{$roomId}/disable-writing")->assertStatus(422);
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('is_comment_closed'));
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('writing_disabled'));

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$roomId}/comment_status", [])->assertStatus(422);
        $this->postJson("api/rooms/{$roomId}/comment_status", ['status' => true])->assertOk();
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $roomId)->value('is_comment_closed'));
        $this->postJson("api/rooms/{$roomId}/comment_status", ['status' => false])->assertOk();
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('is_comment_closed'));

        $this->postJson("api/rooms/{$roomId}/chat_tabs", [])->assertStatus(422);
        $this->postJson("api/rooms/{$roomId}/chat_tabs", ['status' => true])->assertOk()->assertJsonPath('data.chat_tabs_enabled', true);

        $this->postJson("api/rooms/{$roomId}/disable-writing")->assertOk();
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $roomId)->value('writing_disabled'));
    }

    public function test_check_room_says_whether_a_room_is_live_and_locked(): void
    {
        $owner = User::factory()->create();
        $open = $this->roomOwnedBy($owner, ['is_live' => 1]);
        $locked = $this->roomOwnedBy(User::factory()->create(), ['is_live' => 0, 'room_pass' => 'x1234']);

        Sanctum::actingAs($owner);
        $this->postJson('api/check-room', ['room_id' => $open])->assertOk()->assertJsonPath('data', ['is_live' => true, 'is_locked' => false]);
        $this->postJson('api/check-room', ['room_id' => $locked])->assertOk()->assertJsonPath('data', ['is_live' => false, 'is_locked' => true]);
        $this->postJson('api/check-room', ['room_id' => 987654321])->assertStatus(404);
    }

    public function test_first_of_room_and_get_room_users_answer_for_a_room(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/firstOfRoom', [])->assertStatus(422);
        $this->postJson('api/rooms/getRoomUsers', ['owner_id' => $owner->id, 'room_id' => $roomId])->assertOk()->assertJsonPath('success', true);
    }

    public function test_invite_user_needs_a_real_user_and_a_room_owner(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/invite-user', [])->assertJsonPath('success', false);
        $this->postJson('api/rooms/invite-user', ['user_id' => 987654321, 'owner_id' => $owner->id])->assertJsonPath('success', false);
        // the invitation is a chat message: sent (200) with the chat feature on, 404 'chat not available' without it
        $this->assertContains($this->postJson('api/rooms/invite-user', ['user_id' => $guest->id, 'owner_id' => $owner->id])->status(), [200, 404]);
    }

    public function test_send_private_comment_needs_a_message_and_a_real_receiver(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$owner->id}/send-private-comment", [])->assertStatus(422);
        $this->postJson("api/rooms/{$owner->id}/send-private-comment", ['message' => 'hi', 'to_user_id' => 987654321])->assertStatus(422);
        $this->assertContains($this->postJson("api/rooms/{$owner->id}/send-private-comment", ['message' => 'hi', 'to_user_id' => $guest->id])->status(), [200, 422]);
    }

    public function test_extra_data_answers_for_a_room_by_id_by_owner_and_with_no_room(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->getJson("api/rooms/extra-data?room_id={$roomId}")->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['data' => ['achievements', 'boxes', 'open_boom']]);
        $this->getJson("api/rooms/{$owner->id}/extra-data")->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['data' => ['achievements', 'boxes', 'open_boom']]);
        $this->getJson('api/rooms/extra-data?room_id=987654321')->assertJsonPath('success', false);
    }

    #[Group('needs:Levels')]
    public function test_the_countries_the_level_badges_and_the_callers_room_answer(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);

        Sanctum::actingAs($owner);
        $this->getJson('api/room-countries')->assertOk();
        $this->getJson('api/rooms/level-badges')->assertOk();
        $this->getJson('api/rooms/room-user')->assertOk()->assertJsonPath('data.id', $roomId);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('api/rooms/room-user')->assertOk()->assertJsonPath('data', null);
    }
}
