<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Entities\Room;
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
 * The panel's per-mode switch (settings.room_mode_{id}) must be REFUSED by the
 * API, not merely absent from the app UI. Every writer of rooms.mode is covered:
 *   1. POST change_room_mode          (RoomRepoService::changeMode)
 *   2. POST rooms/change-mic-mode     (RoomRepoService::changeModeMic)
 *   3. POST rooms/{owner}/edit        (EnteranceController::changeMode)
 *   4. POST rooms/create              (RoomRepoService::changeModeCreateRoom)
 */
class RoomModeSwitchGuardTest extends TestCase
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

    private function switchMode(int $mode, string $value): void
    {
        $key = RoomModeService::settingKey($mode);
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget($key); // getSettingCash caches forever under the bare key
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

    public function test_change_room_mode_is_refused_when_the_mode_is_switched_off(): void
    {
        $this->switchMode(7, '0');
        [, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/change_room_mode', ['mode' => 7, 'room_id' => $room->id])
            ->assertStatus(404);

        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_change_room_mode_is_allowed_when_the_mode_is_switched_on(): void
    {
        $this->switchMode(7, '1');
        [, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/change_room_mode', ['mode' => 7, 'room_id' => $room->id])
            ->assertStatus(201);

        $this->assertEquals(7, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_a_mode_with_no_setting_row_stays_allowed(): void
    {
        [, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/change_room_mode', ['mode' => 9, 'room_id' => $room->id])
            ->assertStatus(201);

        $this->assertEquals(9, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    // ── a falsy mode is a mode, not a missing param (#90) ───────────────────

    /**
     * Both routes checked `$request->mode == null`, so a JSON 0 or false
     * answered 422 "missing param" before the gate ever saw it. 0 is sent, and
     * it is not an audio-room mode (it was the live copy of the 9-seat layout,
     * and live streams have no modes), so the gate is what must refuse it.
     */
    public function test_change_room_mode_refuses_mode_0_through_the_gate(): void
    {
        [, $room] = $this->makeOwnerWithRoom();

        foreach ([0, '0', false] as $mode) {
            $this->postJson('api/change_room_mode', ['mode' => $mode, 'room_id' => $room->id])
                ->assertStatus(404)
                ->assertJsonPath('message', __('this feature stopped'));
        }

        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_change_mic_mode_refuses_mode_0_through_the_gate(): void
    {
        [$owner, $room] = $this->makeOwnerWithRoom();

        foreach ([0, '0', false] as $mode) {
            $this->postJson('api/rooms/change-mic-mode', ['mode' => $mode, 'owner_id' => $owner->id])
                ->assertStatus(404)
                ->assertJsonPath('message', __('this feature stopped'));
        }

        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    public function test_a_mode_that_was_not_sent_is_still_a_missing_param(): void
    {
        [$owner, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/change_room_mode', ['room_id' => $room->id])->assertStatus(422);
        $this->postJson('api/change_room_mode', ['mode' => null, 'room_id' => $room->id])->assertStatus(422);
        $this->postJson('api/rooms/change-mic-mode', ['owner_id' => $owner->id])->assertStatus(422);
        $this->postJson('api/rooms/change-mic-mode', ['mode' => '', 'owner_id' => $owner->id])->assertStatus(422);
    }

    // ── path 2: change-mic-mode (the writer that had no gate at all) ────────

    public function test_change_mic_mode_is_refused_when_the_mode_is_switched_off(): void
    {
        $this->switchMode(6, '0');
        [$owner, $room] = $this->makeOwnerWithRoom();

        $this->postJson('api/rooms/change-mic-mode', ['mode' => 6, 'owner_id' => $owner->id])
            ->assertStatus(404);

        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    // ── path 3: rooms/{owner}/edit ──────────────────────────────────────────

    public function test_room_edit_is_refused_when_the_mode_is_switched_off(): void
    {
        $this->switchMode(8, '0');
        // NOTE: the {id} of rooms/{id}/edit is the OWNER uid (RoomRepo::findByType).
        [$owner, $room] = $this->makeOwnerWithRoom();

        $this->postJson("api/rooms/{$owner->id}/edit", ['mode' => 8, 'type' => 'audio'])
            ->assertStatus(400);

        $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'));
    }

    // ── path 4: room create ─────────────────────────────────────────────────

    public function test_room_create_is_refused_when_the_mode_is_switched_off(): void
    {
        $this->switchMode(9, '0');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->post('api/rooms/create', [
            'room_name' => 'QA Couples', 'type' => 'audio', 'mode' => 9, 'room_cover' => $this->fakeRoomCover(),
        ])->assertStatus(400);

        $this->assertEquals(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }

    // ── the default layouts are switchable too (owner, 2026-09-16) ──────────

    public function test_a_default_layout_is_an_ordinary_mode_now(): void
    {
        // It used to ignore the row and report open. The owner could then never
        // close a default layout he did not want, so the "always on" pin is
        // gone and the row is honoured like any other mode's.
        $this->switchMode(3, '0');

        $this->assertFalse(RoomModeService::enabled(3));
        $this->assertTrue(RoomModeService::isBlocked(3));
    }

    /**
     * The reason the pin existed: a closed layout is handed to the engine as a
     * DOWNGRADE target, so falling back to one the API then refuses would be
     * worse than the original bug. With mode 3 closed the audio fallback has to
     * move to another OPEN layout by itself.
     */
    public function test_the_fallback_moves_off_a_closed_default_layout(): void
    {
        $this->switchMode(3, '0');

        $fallback = RoomModeService::defaultMode();

        $this->assertNotSame(RoomModeService::DEFAULT_AUDIO, $fallback);
        $this->assertTrue(RoomModeService::enabled($fallback), 'fell back to a mode the API refuses');
        $this->assertTrue(RoomModeService::MODES[$fallback]['layout'], 'fell back to something that is not a seat layout');
        $this->assertNotNull(RoomModeService::seats($fallback));
    }

    /** The default and its nearest neighbours closed: it still lands on an open layout. */
    public function test_the_fallback_survives_the_nearest_layouts_being_closed(): void
    {
        $this->switchMode(3, '0');
        $this->switchMode(8, '0');
        $this->switchMode(9, '0');

        $fallback = RoomModeService::defaultMode();

        $this->assertTrue(RoomModeService::enabled($fallback), 'fell back to a closed mode');
        $this->assertTrue(RoomModeService::MODES[$fallback]['layout'], 'fell back to a non-layout');
    }

    // ── the app payload reads the same source as the gate ───────────────────

    public function test_enabled_ids_drops_a_switched_off_mode(): void
    {
        $this->switchMode(7, '0');

        $ids = RoomModeService::enabledIds();

        $this->assertNotContains(7, $ids);
        $this->assertContains(3, $ids, 'a mode nobody touched stopped being published');
    }

    // ── stream token: the only hook on the live in-room path ────────────────

    public function test_a_switched_off_layout_is_downgraded_to_the_audio_default(): void
    {
        $this->switchMode(7, '0');

        $this->assertFalse(RoomModeService::enabled(7));
        $this->assertSame(RoomModeService::DEFAULT_AUDIO, RoomModeService::defaultMode());
        $this->assertSame(9, RoomModeService::seats(RoomModeService::DEFAULT_AUDIO));
    }

    // ── a mode outside the catalogue (owner, 2026-09-16: Game is gone) ──────

    /**
     * Mode 4 (Game) was removed from the catalogue. enabled() reports any id
     * outside the catalogue as open, and none of these writers validated the
     * value themselves, so without the gate refusing unknown ids a request
     * with mode=4 - or mode=42 - was written straight into rooms.mode. The
     * game_id is real, so the only thing that can refuse mode 4 is the gate.
     */
    private function unknownModes(): array
    {
        // the rooms never read the games' table: a real game row exists only where the games feature is installed. The column that picks the
        // screen of a game is screen_mode now (the games' migration of 11-06 added it and the code reads it); a database that still has only the old
        // in_room column gets the row through that one.
        $screen = \Illuminate\Support\Facades\Schema::hasColumn('all_games', 'screen_mode') ? 'screen_mode' : 'in_room';
        $gameId = \Illuminate\Support\Facades\Schema::hasTable('all_games')
            ? DB::table('all_games')->insertGetId([
                'name' => 'QA Game', 'mini_url' => 'https://example.test/g', 'url' => 'https://example.test/g',
                'is_enable' => 1, 'type' => 1, $screen => 1, 'created_at' => now(), 'updated_at' => now(),
            ])
            : 1;

        return [4 => ['game_id' => $gameId], 42 => []];
    }

    public function test_change_room_mode_refuses_a_mode_outside_the_catalogue(): void
    {
        foreach ($this->unknownModes() as $mode => $extra) {
            [, $room] = $this->makeOwnerWithRoom();

            $this->postJson('api/change_room_mode', ['mode' => $mode, 'room_id' => $room->id] + $extra)
                ->assertStatus(404);

            $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'), "mode {$mode} was written");
        }
    }

    public function test_change_mic_mode_refuses_a_mode_outside_the_catalogue(): void
    {
        foreach ($this->unknownModes() as $mode => $extra) {
            [$owner, $room] = $this->makeOwnerWithRoom();

            $this->postJson('api/rooms/change-mic-mode', ['mode' => $mode, 'owner_id' => $owner->id] + $extra)
                ->assertStatus(404);

            $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'), "mode {$mode} was written");
        }
    }

    public function test_room_edit_refuses_a_mode_outside_the_catalogue(): void
    {
        foreach ($this->unknownModes() as $mode => $extra) {
            [$owner, $room] = $this->makeOwnerWithRoom();

            $this->postJson("api/rooms/{$owner->id}/edit", ['mode' => $mode, 'type' => 'audio'] + $extra)
                ->assertStatus(400);

            $this->assertEquals(1, DB::table('rooms')->where('id', $room->id)->value('mode'), "mode {$mode} was written");
        }
    }

    public function test_room_create_refuses_a_mode_outside_the_catalogue(): void
    {
        foreach ($this->unknownModes() as $mode => $extra) {
            $owner = User::factory()->create();
            Sanctum::actingAs($owner);

            $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'mode' => $mode, 'room_cover' => $this->fakeRoomCover()] + $extra)
                ->assertStatus(400);

            $this->assertEquals(0, DB::table('rooms')->where('uid', $owner->id)->count(), "a room was created in mode {$mode}");
        }
    }
}
