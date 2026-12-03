<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Setting;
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
 * rooms/create handed $request->all() to Room::create on a model with
 * $guarded = [], so a client could write any rooms column on its own room:
 * promotion flags, ranking, level, room admins, the diamond target.
 */
class RoomCreateMassAssignmentTest extends TestCase
{
    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'settings', 'configs', 'all_games'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();
        Storage::fake('images');
        DB::table('configs')->where('name', 'paid_room')->delete();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function closeMode(int $mode): void
    {
        $key = RoomModeService::settingKey($mode);
        Setting::updateOrCreate(['key' => $key], ['value' => '0']);
        Cache::forget($key);
    }

    public function test_server_owned_columns_are_not_written_on_create(): void
    {
        $gameId = DB::table('all_games')->insertGetId([
            'name' => 'QA Game', 'mini_url' => 'https://example.test/g', 'url' => 'https://example.test/g',
            'is_enable' => 1, 'type' => 1, 'screen_mode' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->post('api/rooms/create', [
            'room_name' => 'QA', 'type' => 'audio',
            'is_top' => 1, 'pin' => 1, 'sort_num' => 99999, 'hot' => 999999999,
            'is_recommended' => 1, 'top_room' => 1, 'level' => 99, 'exp' => 9999999,
            'room_admin' => '1,2,3', 'max_admin' => 200, 'is_pk_custom' => 1,
            'game_id' => $gameId, 'target_lifetime_diamonds' => 123456789,
            'uid' => 1, 'numid' => '1234',
            'room_cover' => $this->fakeRoomCover(),
        ])->assertStatus(200);

        $room = DB::table('rooms')->where('uid', $owner->id)->first();
        $this->assertNotNull($room, 'no room was created');

        $this->assertNotEquals(1, $room->is_top);
        $this->assertEquals(0, $room->pin);
        $this->assertEquals(0, $room->sort_num);
        $this->assertNull($room->hot);
        $this->assertNotEquals(1, $room->is_recommended);
        $this->assertEquals(0, $room->top_room);
        $this->assertNull($room->level);
        $this->assertNull($room->exp);
        $this->assertNull($room->room_admin);
        $this->assertEquals(0, $room->max_admin);
        $this->assertEquals(0, $room->is_pk_custom);
        $this->assertNull($room->game_id);
        $this->assertEquals(0, $room->target_lifetime_diamonds);
        $this->assertNotEquals('1234', $room->numid);
    }

    public function test_the_fields_the_app_sends_are_stored(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        // room_type has to be an enabled category now (#88).
        $classId = DB::table('room_categories')->insertGetId([
            'parent_id' => 0, 'name' => 'QA class', 'enable' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $typeId = DB::table('room_categories')->insertGetId([
            'parent_id' => $classId, 'name' => 'QA type', 'enable' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('api/rooms/create', [
            'room_name' => 'QA Name', 'room_description' => 'QA Intro', 'room_intro' => 'old key', 'room_type' => (string) $typeId,
            'room_pass' => '4321', 'type' => 'audio',
            'room_cover' => $this->fakeRoomCover(),
        ])->assertStatus(200);

        $room = DB::table('rooms')->where('uid', $owner->id)->first();
        $this->assertSame('QA Name', $room->room_name);
        $this->assertSame('QA Intro', $room->room_description, 'room_description is the key; the old room_intro key is not read');
        $this->assertSame((string) $typeId, (string) $room->room_type);
        $this->assertSame('4321', $room->room_pass);
        $this->assertSame('audio', $room->type);
        $this->assertNotEmpty($room->numid);
    }

    public function test_a_room_created_without_type_is_an_audio_room_in_an_open_layout(): void
    {
        $this->closeMode(3);
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'room_cover' => $this->fakeRoomCover()])->assertStatus(200);

        $room = DB::table('rooms')->where('uid', $owner->id)->first();
        $this->assertSame('audio', $room->type);
        $this->assertSame(RoomModeService::defaultMode(), (string) $room->mode);
        $this->assertFalse(RoomModeService::isBlocked($room->mode));
    }

    /** Live streams are not made by the rooms any more (live split, 10-26): the create refuses a live type and writes nothing. */
    public function test_a_live_create_is_refused_and_writes_no_room(): void
    {
        $this->closeMode(3);
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'live', 'room_cover' => $this->fakeRoomCover()])->assertStatus(400);

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }
}
