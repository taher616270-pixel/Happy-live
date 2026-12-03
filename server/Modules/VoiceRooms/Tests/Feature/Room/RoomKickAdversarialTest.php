<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Modules\VoiceRooms\Repositories\RoomBlacklistRepository;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * The adversarial review of the kick / ban / block list (Mariam, 11-29): who may do what, what the token and enter_room refuse whatever the engine did,
 * what a lost race or a failed engine call may never leave behind.
 */
class RoomKickAdversarialTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeStreamEngine();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
    }

    protected function tearDown(): void
    {
        VoiceRoomsServiceProvider::registerFeatureCalls();
        parent::tearDown();
    }

    private function bans(): RoomBlacklistRepository
    {
        return app(RoomBlacklistRepository::class);
    }

    private function setup2(): array
    {
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner);
        foreach ([$owner, $target] as $u) {
            DB::table('room_visitors')->insertOrIgnore(['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$owner, $target, $roomId];
    }

    private function engineWrites(): array
    {
        return Http::recorded()->map(fn ($p) => [$p[0]->method(), parse_url($p[0]->url(), PHP_URL_PATH)])
            ->filter(fn ($c) => str_contains($c[1], '/rooms/') && $c[0] !== 'GET')->values()->all();
    }

    private function engineBanFails(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn (Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/rooms/ban') ? Http::response(['error' => 'down'], 500) : Http::response(['token' => 'qa-token', 'ok' => true], 200));
    }

    public function test_stranger_cannot_kick_ban_block_unblock_or_list(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(403);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(403);
        $this->postJson('api/rooms/kick_out_of_room', ['owner_id' => $owner->id, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(403);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        $this->postJson('api/rooms/black-list', ['room_id' => $roomId])->assertStatus(403);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
        $this->assertSame([], $this->engineWrites());

        $this->bans()->addBan($roomId, $target->id, $owner->id, null, 'x');
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_the_target_and_an_owner_of_another_room_cannot_lift_or_kick(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $otherOwner = User::factory()->create();
        $this->roomOwnedBy($otherOwner);
        $this->bans()->addBan($roomId, $target->id, $owner->id, null, 'x');
        Sanctum::actingAs($target);
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        Sanctum::actingAs($otherOwner);
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(403);
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_granular_admin_powers(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $kicker = User::factory()->create();
        $banner = User::factory()->create();
        $repo = app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class);
        $repo->addAdmin($roomId, $kicker->id, $owner->id, ['kick_from_room']);
        $repo->addAdmin($roomId, $banner->id, $owner->id, ['ban_users']);

        Sanctum::actingAs($kicker);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(403);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertOk();
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertStatus(403);
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id));

        Sanctum::actingAs($banner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => User::factory()->create()->id, 'minutes' => 5])->assertStatus(403);
        $st = $this->postJson('api/rooms/black-list', ['room_id' => $roomId])->getStatusCode();
        $this->assertSame(200, $st, 'an admin sees the list he unblocks from');
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_service_streaming_must_not_bypass_the_token_guard_when_the_engine_ban_failed(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $this->engineBanFails();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertOk();
        $this->mintStreamToken($target, $roomId)->assertStatus(403);
        Sanctum::actingAs($target);
        $r = $this->postJson('/api/stream/token', ['room_name' => (string) $roomId, 'service' => 'streaming']);
        $this->assertSame(403, $r->getStatusCode(), 'the guard must not depend on the service the client names');
    }

    public function test_enter_room_refuses_a_blacklisted_person(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $this->bans()->addBan($roomId, $target->id, $owner->id, null, 'x');
        $r = $this->enterRoom($target, $roomId);
        $this->assertSame(403, $r->getStatusCode());
        $this->assertSame('user_banned', $r->json('data.code'));
    }

    public function test_minutes_values(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        Sanctum::actingAs($owner);
        foreach ([['-5', 300], ['abc', 300], ['0', 300], ['1e9', 86400], ['1440', 86400], ['1441', 86400], ['999999999999999999999', 86400]] as [$m, $secs]) {
            $this->bans()->removeBan($roomId, $target->id);
            $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => $m])->assertOk();
            $this->assertEqualsWithDelta($secs, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 5, "minutes=$m");
        }
    }

    public function test_add_block_duration_is_not_the_kick_cap(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        Sanctum::actingAs($owner);
        $r = $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id, 'duration' => 31536000]);
        $this->assertSame(200, $r->getStatusCode(), 'add-block is the block list, not the 24 hours kick');
        $this->assertGreaterThan(86400, (int) $this->bans()->getTimeRemaining($roomId, $target->id));
    }

    public function test_unban_when_the_engine_unban_fails_does_not_say_done_and_keeps_the_block(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn () => Http::response(['error' => 'down'], 500));
        $r = $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id]);
        $this->assertSame(502, $r->getStatusCode());
        $this->assertTrue($this->bans()->isBlacklisted($roomId, $target->id), 'still on the list, so it can be done again');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->postJson('api/rooms/remove-block', ['room_id' => $roomId, 'user_id' => $target->id])->assertOk();
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_a_weaker_write_never_replaces_a_stronger_ban_whatever_the_order(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        $this->bans()->addBan($roomId, $target->id, $owner->id, null, 'perm');
        $this->bans()->addBan($roomId, $target->id, $owner->id, 300, 'kick');
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id), 'a later timed write must not replace the permanent ban (what a lost race does)');
        $this->bans()->removeBan($roomId, $target->id);
        $this->bans()->addBan($roomId, $target->id, $owner->id, 3600, 'long kick');
        $this->bans()->addBan($roomId, $target->id, $owner->id, 300, 'short kick');
        $this->assertEqualsWithDelta(3600, (int) $this->bans()->getTimeRemaining($roomId, $target->id), 10);
        $this->bans()->addBan($roomId, $target->id, $owner->id, null, 'ban');
        $this->assertTrue($this->bans()->isPermanentBan($roomId, $target->id), 'a ban does replace a kick');
    }

    public function test_vip_protection_on_every_door(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        FeatureCalls::register('vip.privilege_has', 'vip', fn ($u, $k): bool => (int) ($u instanceof User ? $u->id : $u) === $target->id && (int) $k === 9);
        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'type' => 'ban'])->assertStatus(422);
        $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(422);
        $this->postJson('api/rooms/kick_out_of_room', ['owner_id' => $owner->id, 'user_id' => $target->id, 'minutes' => 5])->assertStatus(422);
        $this->postJson('api/rooms/add-block', ['room_id' => $roomId, 'user_id' => $target->id, 'duration' => 600])->assertStatus(422);
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $target->id));
    }

    public function test_owner_cannot_be_banned_and_a_user_that_does_not_exist_is_refused_before_any_write(): void
    {
        [$owner, $target, $roomId] = $this->setup2();
        Sanctum::actingAs($owner);
        $r = $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => 99999999, 'minutes' => 5]);
        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame([], $this->engineWrites(), 'nothing is sent for a user that does not exist');
        $this->assertFalse($this->bans()->isBlacklisted($roomId, 99999999));
        $r = $this->postJson('api/rooms/kick_out_of_room', ['room_id' => $roomId, 'user_id' => $owner->id, 'type' => 'ban']);
        $this->assertSame(422, $r->getStatusCode());
        $this->assertFalse($this->bans()->isBlacklisted($roomId, $owner->id));
    }
}
