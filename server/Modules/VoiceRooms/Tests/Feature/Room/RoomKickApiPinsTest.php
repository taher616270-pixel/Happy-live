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
 * Pins of POST rooms/kick_out_of_room (RoomController::out_room), measured on the code before it moves to its own controller and a kick
 * service: who may kick or ban, what is refused and with which status, and what a kick leaves behind (the ban row, the visitor, the kick
 * record, the target's room pointer). A split that changes any answer below changes what the app sees.
 */
class RoomKickApiPinsTest extends TestCase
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

    /** @return array{0: User, 1: User, 2: int} owner, target (in the room), room id */
    private function roomWithTarget(): array
    {
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        $this->visit($roomId, $owner);
        $this->visit($roomId, $target);
        $target->forceFill(['now_room_uid' => $owner->id])->save();

        return [$owner, $target, $roomId];
    }

    public function test_it_needs_a_login(): void
    {
        $this->postJson('api/rooms/kick_out_of_room', [])->assertUnauthorized();
    }

    public function test_it_answers_422_when_the_target_or_the_room_is_missing_or_unknown(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId])->assertStatus(422)->assertJsonPath('message', 'Invalid data');
        $this->postJson('api/rooms/kick_out_of_room', ['user_id' => $target->id])->assertStatus(422)->assertJsonPath('message', 'Invalid data');
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => 999999999, 'user_id' => $target->id])->assertStatus(422)->assertJsonPath('message', 'Room not found');
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_a_stranger_and_an_admin_without_the_power_are_refused_with_403_and_nothing_changes(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $stranger = User::factory()->create();
        $admin = User::factory()->create();
        $this->visit($roomId, $admin);
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $admin->id, $owner->id, ['mute_users']);

        foreach ([$stranger, $admin] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])
                ->assertStatus(403)->assertJsonPath('message', 'You do not have permission to perform this action');
            $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(403);
        }
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
        $this->assertSame(1, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count());
        $this->assertSame(0, DB::table('kick_records')->where('room_id', $roomId)->count());
    }

    public function test_the_owner_cannot_be_kicked_and_cannot_kick_himself(): void
    {
        [$owner, , $roomId] = $this->roomWithTarget();
        $admin = User::factory()->create();
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $admin->id, $owner->id, null);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $owner->id])->assertStatus(422)->assertJsonPath('message', "Can't kick this user");
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $owner->id, 'type' => 'ban'])->assertStatus(422);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $owner->id));
    }

    public function test_the_owner_kicks_for_minutes_the_target_leaves_and_a_record_is_kept(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 10])
            ->assertOk()->assertJsonPath('message', 'Success');

        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
        $this->assertFalse($this->bans()->isPermanentBan($roomId, $target->id), 'a timed kick is not permanent');
        $this->assertEqualsWithDelta(600, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 5);
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count(), 'the visitor row is gone');
        $this->assertSame(1, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $owner->id)->count(), 'the owner stays');
        $this->assertSame(0, (int) User::find($target->id)->now_room_uid);
        $this->assertSame(1, DB::table('kick_records')->where(['room_id' => $roomId, 'user_id' => $target->id, 'kicked_user_id' => $owner->id])->count());
    }

    public function test_an_admin_with_the_kick_power_kicks_and_one_with_the_ban_power_only_cannot_kick(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $kicker = User::factory()->create();
        $banner = User::factory()->create();
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $kicker->id, $owner->id, ['kick_from_room']);
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $banner->id, $owner->id, ['ban_users']);

        Sanctum::actingAs($banner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(403);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));

        Sanctum::actingAs($kicker);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(403);
        $this->assertFalse($this->bans()->isPermanentBan($roomId, $target->id), 'the kick power does not reach a permanent ban');
    }

    public function test_a_ban_is_permanent_and_needs_the_ban_power(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        $banner = User::factory()->create();
        app(RoomAdministratorRepository::class)->addAdmin($roomId, $banner->id, $owner->id, ['ban_users']);

        Sanctum::actingAs($banner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertOk();

        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id));
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->where('user_id', $target->id)->count());
    }

    public function test_a_kick_is_at_most_24_hours_and_a_bigger_number_is_cut_to_it_never_turned_into_a_ban(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 525600])->assertOk();

        $this->assertFalse($this->bans()->isPermanentBan($roomId, $target->id));
        $this->assertEqualsWithDelta(86400, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 10);
    }

    public function test_a_timed_kick_never_shortens_a_ban_but_a_longer_kick_replaces_a_shorter_one_and_a_ban_overrides_a_kick(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);
        $url = 'api/rooms/kick_out_of_room';

        $this->postJson($url, ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 60])->assertOk();
        $this->postJson($url, ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->assertEqualsWithDelta(3600, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 10, 'the shorter kick did not shorten the longer one');

        $this->postJson($url, ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 120])->assertOk();
        $this->assertEqualsWithDelta(7200, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 10, 'a longer kick replaced it');

        $this->postJson($url, ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertOk();
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id));
        $this->postJson($url, ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id), 'a timed kick does not lift a ban');
    }

    public function test_the_room_can_be_named_by_its_owner_id_instead_of_its_id(): void
    {
        [$owner, $target, $roomId] = $this->roomWithTarget();
        Sanctum::actingAs($owner);

        $this->postJson('api/rooms/kick_out_of_room', ['owner_id' => $owner->id, 'user_id' => $target->id, 'minutes' => 5])->assertOk();

        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
    }
}
