<?php

namespace Modules\VoiceRooms\Tests\Feature\Youtube;

use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;

/**
 * The youtube_status gate must hold on ALL THREE mode-change paths (it used to
 * exist only in RoomRepoService::changeMode, so rooms/{id}/edit and room-create
 * bypassed the admin switch straight into Cinema/mode 5):
 *   1. POST change_room_mode            (RoomRepoService::changeMode)
 *   2. POST rooms/{id}/edit             (EnteranceController::changeMode)
 *   3. room create with mode            (RoomRepoService::create → changeModeCreateRoom)
 */
class YoutubeStatusModeGuardTest extends TestCase
{
    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the meow_qa_test MySQL database');
        }
        foreach (['users', 'rooms', 'settings', 'room_microphones'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake(); // swallow PushStreamDataJob — no engine in tests
        Storage::fake('images');

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function setYoutubeStatus(string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'youtube_status'], ['value' => $value]);
        Cache::forget('youtube_status'); // getSettingCash caches forever under the bare key
    }

    private function makeOwnerWithRoom(int $mode = 1): array
    {
        $owner = User::factory()->create();
        // Raw insert: RoomObserver::creating force-sets mode=3 for audio rooms,
        // which would silently override the mode under test.
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => $mode, 'room_pass' => null, 'type' => 'audio',
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($owner);
        return [$owner, Room::withoutProfileAppends()->find($roomId)];
    }

    // ── path 1: change_room_mode ────────────────────────────────────────────

    public function test_change_room_mode_blocks_cinema_when_youtube_disabled(): void
    {
        $this->setYoutubeStatus('0');
        [, $room] = $this->makeOwnerWithRoom();

        $res = $this->postJson('api/change_room_mode', ['mode' => 5, 'room_id' => $room->id]);

        $res->assertStatus(404);
        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_change_room_mode_allows_cinema_when_youtube_enabled(): void
    {
        $this->setYoutubeStatus('1');
        [, $room] = $this->makeOwnerWithRoom();

        $res = $this->postJson('api/change_room_mode', ['mode' => 5, 'room_id' => $room->id]);

        $res->assertStatus(201);
        $this->assertEquals(5, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_change_room_mode_disabled_youtube_does_not_block_other_modes(): void
    {
        $this->setYoutubeStatus('0');
        [, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/change_room_mode', ['mode' => 2, 'room_id' => $room->id])
            ->assertStatus(201);
        $this->assertEquals(2, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    // ── path 2: rooms/{id}/edit ─────────────────────────────────────────────

    public function test_room_edit_blocks_cinema_when_youtube_disabled(): void
    {
        $this->setYoutubeStatus('0');
        // NOTE: the {id} of rooms/{id}/edit is the OWNER uid (RoomRepo::findByType).
        [$owner, $room] = $this->makeOwnerWithRoom();

        $res = $this->postJson("api/rooms/{$owner->id}/edit", ['mode' => 5, 'type' => 'audio']);

        $res->assertStatus(400);
        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_room_edit_allows_cinema_when_youtube_enabled(): void
    {
        $this->setYoutubeStatus('1');
        [$owner, $room] = $this->makeOwnerWithRoom();

        $this->postJson("api/rooms/{$owner->id}/edit", ['mode' => 5, 'type' => 'audio'])
            ->assertStatus(200);
        $this->assertEquals(5, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    // ── path 3: room create with mode ───────────────────────────────────────

    public function test_room_create_blocks_cinema_mode_when_youtube_disabled(): void
    {
        $this->setYoutubeStatus('0');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $res = $this->post('api/rooms/create', [
            'room_name' => 'QA Cinema', 'type' => 'audio', 'mode' => 5, 'room_cover' => $this->fakeRoomCover(),
        ]);

        $res->assertStatus(400);
        // No orphan row was created for this owner.
        $this->assertEquals(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }

    // ── unified mode map ────────────────────────────────────────────────────

    public function test_mode_name_map_is_complete_and_defaults_to_topcenter(): void
    {
        $this->assertSame('party', RoomModeService::name(1));
        $this->assertSame('seats12', RoomModeService::name(2));
        $this->assertSame('cinema', RoomModeService::name(5));
        $this->assertSame('seats2', RoomModeService::name(6));
        $this->assertSame('seats22', RoomModeService::name(7));
        $this->assertSame('eight', RoomModeService::name(8));
        $this->assertSame('seats8', RoomModeService::name(9));
        $this->assertSame('topCenter', RoomModeService::name(3));
        $this->assertSame('topCenter', RoomModeService::name(0));
        // 4 (Game) was removed: like any id outside the map it names nothing.
        $this->assertSame('topCenter', RoomModeService::name(4));
        // string/int inputs behave identically (requests send both)
        $this->assertSame('cinema', RoomModeService::name('5'));
    }
}