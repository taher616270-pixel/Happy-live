<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

/**
 * The charisma toggle (a setting of the rooms; it was the charisma add-on).
 *
 * What it is, read from the code: ONE endpoint, POST
 * api/charisma/change-status. It flips rooms.charizma_status, stamps
 * charizma_timestamp when it turns on and clears it when it turns off, empties
 * the room's server-side charisma totals (RoomCharismaStore, Redis hash
 * room:{id}:charisma) on every flip so a new round starts at zero, and tells
 * the room startCharisma / closeCharisma. The whole route sits behind the
 * `charizma` app feature.
 */
class CharismaStatusToggleTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> Redis keys RoomCharismaStore::reset() deleted */
    private array $resetKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();

        // The charisma store is a Redis hash on the `fairluck` connection. The
        // suite has no Redis, so record what reset() deletes instead.
        $store = Mockery::mock();
        $store->shouldReceive('del')->andReturnUsing(function ($key) {
            $this->resetKeys[] = $key;

            return 1;
        });
        Redis::shouldReceive('connection')->with('fairluck')->andReturn($store);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function roomOf(User $owner, bool $charisma = false, ?int $stamp = null): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'room_status' => 1,
            'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room', 'muted_users' => '',
            'charizma_status' => $charisma, 'charizma_timestamp' => $stamp,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function room(int $id): object
    {
        return DB::table('rooms')->where('id', $id)->first(['charizma_status', 'charizma_timestamp']);
    }

    /** @return list<string> the startCharisma / closeCharisma cues pushed to $roomId */
    private function cuesSentTo(int $roomId): array
    {
        $cues = [];

        foreach (Queue::pushed(PushStreamDataJob::class) as $job) {
            [$roomName, $payload] = (fn () => [$this->roomName, $this->payload])->call($job);
            if ($roomName !== (string) $roomId) {
                continue;
            }

            $content = json_decode((string) (json_decode($payload, true)['MessageContent'] ?? ''), true);
            $cues[] = $content['messageContent']['message'] ?? null;
        }

        return $cues;
    }

    public function test_turning_charisma_on_stamps_the_start_resets_the_totals_and_cues_the_room(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner);

        Sanctum::actingAs($owner);
        $before = now()->timestamp;
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])
            ->assertOk()
            ->assertJsonPath('data.room_id', $roomId)
            ->assertJsonPath('data.charisma_status', true);

        $room = $this->room($roomId);
        $this->assertSame(1, (int) $room->charizma_status);
        $this->assertGreaterThanOrEqual($before, (int) $room->charizma_timestamp);
        $this->assertSame(["room:{$roomId}:charisma"], $this->resetKeys);
        $this->assertSame(['startCharisma'], $this->cuesSentTo($roomId));
    }

    public function test_turning_charisma_off_clears_the_stamp_resets_the_totals_and_cues_the_room(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner, true, now()->timestamp - 600);

        Sanctum::actingAs($owner);
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])
            ->assertOk()
            ->assertJsonPath('data.charisma_status', false);

        $room = $this->room($roomId);
        $this->assertSame(0, (int) $room->charizma_status);
        $this->assertNull($room->charizma_timestamp);
        $this->assertSame(["room:{$roomId}:charisma"], $this->resetKeys);
        $this->assertSame(['closeCharisma'], $this->cuesSentTo($roomId));
    }

    public function test_an_unknown_room_is_a_404_and_touches_nothing(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('api/charisma/change-status', ['room_id' => 999999999])->assertStatus(404);

        $this->assertSame([], $this->resetKeys);
        Queue::assertNotPushed(PushStreamDataJob::class);
    }

    public function test_the_toggle_is_refused_while_the_charizma_feature_is_off(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'charizma'], ['status' => 0, 'updated_at' => now()]);
        Cache::flush();

        $owner = User::factory()->create();
        // charisma is ON in the room: a toggle that got through would turn it off and clear the stamp
        $roomId = $this->roomOf($owner, true, 111);

        Sanctum::actingAs($owner);
        // the base's appFeatureEnable:charizma answers the route of a switched-off switch row with 403 and its own message
        // (the charisma is a setting inside the rooms now: no add-on module gate stands in front of it any more)
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])
            ->assertStatus(403)
            ->assertJsonPath('message', __('This feature has not been activated for you'));

        $this->assertSame(1, (int) $this->room($roomId)->charizma_status);
        $this->assertSame(111, (int) $this->room($roomId)->charizma_timestamp);
        $this->assertSame([], $this->resetKeys);
    }

    public function test_the_toggle_needs_a_signed_in_user(): void
    {
        $this->postJson('api/charisma/change-status', ['room_id' => 1])->assertStatus(401);
    }

    /** change-status is for the owner of the room or an admin of it, like every other room control; a refusal has no side effects. */
    public function test_a_stranger_cannot_toggle_someone_elses_room(): void
    {
        $victim = User::factory()->create();
        $roomId = $this->roomOf($victim, true, now()->timestamp - 600);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])->assertStatus(403);

        $this->assertSame(1, (int) $this->room($roomId)->charizma_status);
        $this->assertSame([], $this->resetKeys);
        Queue::assertNotPushed(PushStreamDataJob::class);
    }

    public function test_an_admin_of_another_room_cannot_toggle_this_one(): void
    {
        $victim = User::factory()->create();
        $roomId = $this->roomOf($victim);

        $admin = User::factory()->create();
        $otherRoom = $this->roomOf(User::factory()->create());
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)->addAdmin($otherRoom, $admin->id);

        Sanctum::actingAs($admin);
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])->assertStatus(403);

        $room = $this->room($roomId);
        $this->assertSame(0, (int) $room->charizma_status);
        $this->assertNull($room->charizma_timestamp);
        $this->assertSame([], $this->resetKeys);
        Queue::assertNotPushed(PushStreamDataJob::class);
    }

    public function test_a_room_admin_can_toggle_the_room(): void
    {
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner);

        $admin = User::factory()->create();
        app(\Modules\VoiceRooms\Repositories\RoomAdministratorRepository::class)->addAdmin($roomId, $admin->id, $owner->id, ['music']);

        Sanctum::actingAs($admin);
        $this->postJson('api/charisma/change-status', ['room_id' => $roomId])
            ->assertOk()
            ->assertJsonPath('data.charisma_status', true);

        $this->assertSame(1, (int) $this->room($roomId)->charizma_status);
        $this->assertSame(["room:{$roomId}:charisma"], $this->resetKeys);
        $this->assertSame(['startCharisma'], $this->cuesSentTo($roomId));
    }
}
