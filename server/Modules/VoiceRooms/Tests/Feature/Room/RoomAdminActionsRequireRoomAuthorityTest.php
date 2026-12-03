<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use Modules\RoomPk\Entities\Pk;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Real HTTP coverage, not service-unit coverage, for every room action that
 * shipped with zero ownership check:
 *
 *   1. POST rooms/close-pk              (PkService::closePk)                      - owner only
 *   2. POST rooms/pk/change-image       (RoomRepoService::changeRoomImage)        - owner only
 *   3. POST rooms/remove_pass           (RoomRepoService::changePasswordRoom)     - owner only
 *   4. POST rooms/{room_id}/disable-writing (RoomRepoService::disableWriting)     - owner or admin with `manage_chat`
 *
 * remove_pass is owner-only, not owner-or-admin: EnteranceController::update()
 * (the only other live writer of room_pass) is owner-only too, and an admin
 * who could clear the password would have no path to set it back.
 *
 * Two blind spots a plain service unit test cannot see, both exercised here
 * with real HTTP requests:
 *
 * 1. Argument-swap wiring bugs. A unit test that constructs the service
 *    directly and passes the right id by hand stays green even if the
 *    controller itself sends the wrong one (`$request->owner_id` instead of
 *    `$request->user()->id`, making `$room->uid == $ownerId` always true).
 *
 * 2. Trusted-body-field wiring bugs. Every attacker request below also sends
 *    `owner_id`/`user_id`/`uid`/`acting_id` = the victim owner's id, so a
 *    controller that ever reads any of those instead of the authenticated
 *    user (e.g. `$request->acting_id ?: Auth::id()`) fails these tests
 *    instead of silently shipping a full impersonation backdoor.
 *
 * Queue::assertNotPushed(PushStreamDataJob) proves the rejection happens
 * BEFORE any broadcast to the room's viewers, not just before the DB write.
 */
class RoomAdminActionsRequireRoomAuthorityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires a MySQL test database');
        }
        foreach (['users', 'rooms', 'pks'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Queue::fake();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function makeRoom(int $ownerId, array $overrides = []): Room
    {
        $roomId = DB::table('rooms')->insertGetId(array_merge([
            'uid' => $ownerId, 'mode' => 1, 'room_pass' => 'secret',
            'type' => 'audio', 'room_status' => 1,
            'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room ' . uniqid(),
            'muted_users' => '', 'writing_disabled' => 0, 'is_pk_custom' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        return Room::withoutProfileAppends()->find($roomId);
    }

    /**
     * Every alias an attacker might try to smuggle in as "who is acting",
     * all pointed at the victim owner. A controller trusting any one of
     * these instead of the authenticated user must fail these tests.
     */
    private function forgedIdentity(int $ownerId): array
    {
        return ['owner_id' => $ownerId, 'user_id' => $ownerId, 'uid' => $ownerId, 'acting_id' => $ownerId];
    }

    // ── 1. close-pk ──────────────────────────────────────────────────────

    private function makeActivePk(Room $room): Pk
    {
        return Pk::query()->create([
            'room_id' => $room->id, 'status' => 1,
            't1_score' => 40, 't2_score' => 10,
            'start_at' => now()->subMinute(), 'end_at' => now()->addMinutes(5),
        ]);
    }

    public function test_close_pk_is_refused_to_a_third_party(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        $pk = $this->makeActivePk($room);

        Sanctum::actingAs($attacker);
        $this->postJson('api/rooms/close-pk', ['pk_id' => $pk->id] + $this->forgedIdentity($owner->id))
            ->assertStatus(407)
            ->assertJsonPath('message', __('Already closed'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame(1, $pk->fresh()->status, 'a rejected close must not close the battle');
    }

    public function test_close_pk_succeeds_for_the_room_owner(): void
    {
        $owner = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        $pk = $this->makeActivePk($room);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/close-pk', ['pk_id' => $pk->id])
            ->assertStatus(201);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertSame(0, $pk->fresh()->status);
    }

    // ── 2. pk/change-image ───────────────────────────────────────────────

    public function test_change_image_is_refused_to_a_third_party(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($attacker);
        $this->postJson('api/rooms/pk/change-image', $this->forgedIdentity($owner->id))
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertFalse((bool) $room->fresh()->is_pk_custom);
    }

    public function test_change_image_succeeds_for_the_room_owner(): void
    {
        $owner = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/pk/change-image', ['owner_id' => $owner->id])
            ->assertStatus(200);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertTrue((bool) $room->fresh()->is_pk_custom);
    }

    // ── 3. remove_pass (owner-only) ──────────────────────────────────────

    public function test_remove_pass_is_refused_to_a_third_party(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($attacker);
        $this->postJson('api/rooms/remove_pass', ['room_id' => $room->id] + $this->forgedIdentity($owner->id))
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame('secret', $room->fresh()->room_pass, 'a rejected attempt must not clear the password');
    }

    public function test_remove_pass_is_refused_to_an_admin(): void
    {
        // Owner-only by design (see class docblock): the admin path was
        // reverted, not merely untested.
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->makeRoom($owner->id, ['room_admin' => (string) $admin->id]);

        Sanctum::actingAs($admin);
        $this->postJson('api/rooms/remove_pass', ['room_id' => $room->id])
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame('secret', $room->fresh()->room_pass);
    }

    public function test_remove_pass_succeeds_for_the_room_owner(): void
    {
        $owner = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/remove_pass', ['room_id' => $room->id])
            ->assertStatus(200);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertSame('', $room->fresh()->room_pass);
    }

    // ── 4. {room_id}/disable-writing (owner or manage_chat admin) ───────

    public function test_disable_writing_is_refused_to_a_third_party(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($attacker);
        $this->postJson("api/rooms/{$room->id}/disable-writing", $this->forgedIdentity($owner->id))
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame(0, (int) $room->fresh()->writing_disabled, 'a rejected attempt must not flip writing_disabled');
    }

    public function test_disable_writing_is_refused_to_an_admin_without_manage_chat(): void
    {
        // The DJ-with-`music`-only scenario from the review: a granular admin
        // who does NOT hold manage_chat must not be able to silence the room.
        $owner = User::factory()->create();
        $dj = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
            ->addAdmin($room->id, $dj->id, $owner->id, ['music']);

        Sanctum::actingAs($dj);
        $this->postJson("api/rooms/{$room->id}/disable-writing")
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame(0, (int) $room->fresh()->writing_disabled);
    }

    public function test_disable_writing_succeeds_for_the_room_owner(): void
    {
        $owner = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$room->id}/disable-writing")
            ->assertStatus(200);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertSame(1, (int) $room->fresh()->writing_disabled);
    }

    public function test_disable_writing_succeeds_for_an_admin_with_manage_chat(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
            ->addAdmin($room->id, $admin->id, $owner->id, ['manage_chat']);

        Sanctum::actingAs($admin);
        $this->postJson("api/rooms/{$room->id}/disable-writing")
            ->assertStatus(200);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertSame(1, (int) $room->fresh()->writing_disabled);
    }

    public function test_disable_writing_succeeds_for_a_legacy_csv_admin(): void
    {
        // Legacy CSV admins (rooms.room_admin, no room_administrators row)
        // keep full powers - RoomHelper::can()'s back-compat fallback.
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->makeRoom($owner->id, ['room_admin' => (string) $admin->id]);

        Sanctum::actingAs($admin);
        $this->postJson("api/rooms/{$room->id}/disable-writing")
            ->assertStatus(200);

        Queue::assertPushed(PushStreamDataJob::class);
        $this->assertSame(1, (int) $room->fresh()->writing_disabled);
    }

    // ── 5. {room}/comment_status - disable-writing's sibling, same gate ──
    // (is_comment_closed and writing_disabled both silence the room's chat
    // and both ride the same enter-room payload to viewers - the review
    // caught a bypass here: a DJ scoped to `music` closing writing_disabled
    // got refused, then closed the exact same chat via comment_status,
    // which was still "owner or any admin".)

    public function test_comment_status_is_refused_to_a_third_party(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($attacker);
        $this->postJson("api/rooms/{$room->id}/comment_status", ['status' => true] + $this->forgedIdentity($owner->id))
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        $this->assertSame(0, (int) $room->fresh()->is_comment_closed);
    }

    public function test_comment_status_is_refused_to_an_admin_without_manage_chat(): void
    {
        $owner = User::factory()->create();
        $dj = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
            ->addAdmin($room->id, $dj->id, $owner->id, ['music']);

        Sanctum::actingAs($dj);
        $this->postJson("api/rooms/{$room->id}/comment_status", ['status' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', __('you don not have permission'));

        $this->assertSame(0, (int) $room->fresh()->is_comment_closed);
    }

    public function test_comment_status_succeeds_for_the_room_owner(): void
    {
        $owner = User::factory()->create();
        $room = $this->makeRoom($owner->id);

        Sanctum::actingAs($owner);
        $this->postJson("api/rooms/{$room->id}/comment_status", ['status' => true])
            ->assertStatus(200);

        $this->assertSame(1, (int) $room->fresh()->is_comment_closed);
    }

    public function test_comment_status_succeeds_for_an_admin_with_manage_chat(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $room = $this->makeRoom($owner->id);
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)
            ->addAdmin($room->id, $admin->id, $owner->id, ['manage_chat']);

        Sanctum::actingAs($admin);
        $this->postJson("api/rooms/{$room->id}/comment_status", ['status' => true])
            ->assertStatus(200);

        $this->assertSame(1, (int) $room->fresh()->is_comment_closed);
    }
}
