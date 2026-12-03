<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Repositories\RoomAdministratorRepository;
use Modules\VoiceRooms\Repositories\RoomBlacklistRepository;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * Pins of POST rooms/add-block (RoomController::addBlock) and POST rooms/quit_room (RoomController::quit_room_2), measured on the code
 * before the controller is split: the validation, who may block and the refusals, and what leaving a room changes.
 */
class RoomBlockAndQuitApiPinsTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function bans(): RoomBlacklistRepository
    {
        return app(RoomBlacklistRepository::class);
    }

    private function visit(int $roomId, User $u): void
    {
        DB::table('room_visitors')->insertOrIgnore(['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_add_block_and_quit_need_a_login(): void
    {
        $this->postJson('api/rooms/add-block', [])->assertUnauthorized();
        $this->postJson('api/rooms/quit_room', [])->assertUnauthorized();
    }

    public function test_add_block_validates_its_fields(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/add-block', [])->assertJsonPath('success', false)->assertJsonStructure(['data' => ['room_id', 'user_id']]);
        $this->postJson('api/rooms/add-block', ['room_id' => 999999999, 'user_id' => $owner->id])->assertJsonPath('success', false)->assertJsonStructure(['data' => ['room_id']]);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $owner->id, 'duration' => 30])->assertJsonPath('success', false)->assertJsonStructure(['data' => ['duration']]);
    }

    public function test_add_block_refuses_someone_who_is_not_in_the_room_with_404(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $guest->id])->assertStatus(404)->assertJsonPath('message', 'This user is not in this room');
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $guest->id));
    }

    public function test_add_block_is_refused_to_a_stranger_and_to_an_admin_without_the_ban_power_with_403(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $stranger = User::factory()->create();
        $admin = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $this->visit($roomId, $guest);
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $admin->id, $owner->id, ['kick_from_room']);

        foreach ([$stranger, $admin] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $guest->id])
                ->assertStatus(403)->assertJsonPath('message', 'You do not have permission to perform this action');
        }
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $guest->id));
    }

    public function test_add_block_never_blocks_the_owner_and_answers_400_for_someone_already_blocked(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $admin = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $this->visit($roomId, $owner);
        $this->visit($roomId, $guest);
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $admin->id, $owner->id, ['ban_users']);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $owner->id])->assertStatus(422)->assertJsonPath('message', 'cant block this user');
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $owner->id));

        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $guest->id, 'reason' => 'spam'])->assertOk()->assertJsonPath('message', 'User added to the blacklist');
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $guest->id));
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $guest->id), 'no duration = permanent');
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $guest->id])->assertStatus(400)->assertJsonPath('message', 'This user is already in the blacklist');
    }

    public function test_add_block_with_a_duration_is_a_timed_ban(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $this->visit($roomId, $guest);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $guest->id, 'duration' => 600])->assertOk();

        $this->assertTrue($this->bans()->isBlacklisted($roomId, $guest->id));
        $this->assertFalse($this->bans()->isPermanentBan($roomId, $guest->id));
        $this->assertEqualsWithDelta(600, (int) $this->bans()->getTimeRemaining($roomId, $guest->id), 5);
    }

    public function test_quit_room_needs_a_room_or_an_owner_and_answers_422_without_them(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('api/rooms/quit_room', [])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_a_visitor_quitting_leaves_the_list_gives_up_his_seat_and_clears_his_room_pointer(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $other = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        foreach ([$owner, $guest, $other] as $u) {
            $this->visit($roomId, $u);
        }
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'user_id' => $guest->id, 'position' => 2, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $guest->forceFill(['now_room_uid' => $owner->id])->save();
        Sanctum::actingAs($guest);

        $res = $this->postJson('api/rooms/quit_room', ['owner_id' => $owner->id, 'room_id' => $roomId])->assertOk()->assertJsonPath('message', 'Exited');

        $left = $res->json('data.visitor_ids_list');
        $this->assertNotContains((string) $guest->id, array_map('strval', $left), 'the answer does not list the one who left');
        $this->assertContains((string) $other->id, array_map('strval', $left));
        $this->assertSame(0, DB::table('room_microphones')->where('user_id', $guest->id)->count());
        $this->assertSame(0, (int) User::find($guest->id)->now_room_uid);
    }

    public function test_the_owner_quitting_switches_his_room_off_and_an_unknown_room_answers_400(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner, ['is_afk' => 1]);
        $this->visit($roomId, $owner);
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/quit_room', ['owner_id' => $owner->id, 'room_id' => $roomId])->assertOk();
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('is_afk'));

        $this->postJson('api/rooms/quit_room', ['owner_id' => $owner->id, 'room_id' => 999999999])->assertStatus(400)->assertJsonPath('success', false);
    }
}
