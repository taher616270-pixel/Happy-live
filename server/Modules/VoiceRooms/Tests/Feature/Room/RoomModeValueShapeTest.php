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
 * isBlocked(int|string) let PHP coerce the value before the gate looked at it:
 * 3.5 became 3 and passed, then MySQL rounded the stored value to 4 (a removed
 * mode); 6.5 with mode 7 closed was stored as 7; an array was a TypeError, i.e.
 * a 500. Every writer of rooms.mode is covered.
 */
class RoomModeValueShapeTest extends TestCase
{
    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    /** @var array<string,true> */
    private array $installedBefore = [];

    protected function tearDown(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $installed->setValue(null, $this->installedBefore);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'settings', 'room_microphones'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        // Every add-on mode in the catalogue, whatever add-ons this server has installed (the tests reason about the modes themselves).
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $this->installedBefore = $installed->getValue();
        foreach (array_keys(RoomModeService::ADDON) as $addonMode) {
            RoomModeService::register((string) $addonMode);
        }

        Cache::flush();
        Queue::fake();
        Storage::fake('images');
        DB::table('configs')->where('name', 'paid_room')->delete();

        $key = RoomModeService::settingKey(7);
        Setting::updateOrCreate(['key' => $key], ['value' => '0']);
        Cache::forget($key);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    /** @return array<string, mixed> */
    private function badModes(): array
    {
        return [
            '3.5'      => 3.5,
            '9.5'      => 9.5,
            '6.5'      => 6.5, // rounds to 7, which setUp() closed
            'true'     => true,
            '[1]'      => [1],
            '{"a":1}'  => ['a' => 1],
            '"3.5"'    => '3.5',
        ];
    }

    private function ownerWithRoom(): array
    {
        $owner = User::factory()->create();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio',
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Room', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($owner);

        return [$owner, $roomId];
    }

    public function test_room_create_refuses_a_mode_that_is_not_a_whole_number(): void
    {
        foreach ($this->badModes() as $label => $mode) {
            $owner = User::factory()->create();
            Sanctum::actingAs($owner);

            $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'mode' => $mode, 'room_cover' => $this->fakeRoomCover()])
                ->assertStatus(400);

            $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count(), "a room was created with mode {$label}");
        }
    }

    public function test_room_edit_refuses_a_mode_that_is_not_a_whole_number(): void
    {
        foreach ($this->badModes() as $label => $mode) {
            [$owner, $roomId] = $this->ownerWithRoom();

            $this->postJson("api/rooms/{$owner->id}/edit", ['mode' => $mode, 'type' => 'audio'])
                ->assertStatus(400);

            $this->assertEquals(1, DB::table('rooms')->where('id', $roomId)->value('mode'), "mode {$label} was written");
        }
    }

    public function test_change_room_mode_refuses_a_mode_that_is_not_a_whole_number(): void
    {
        foreach ($this->badModes() as $label => $mode) {
            [, $roomId] = $this->ownerWithRoom();

            $this->postJson('api/change_room_mode', ['mode' => $mode, 'room_id' => $roomId])
                ->assertStatus(404);

            $this->assertEquals(1, DB::table('rooms')->where('id', $roomId)->value('mode'), "mode {$label} was written");
        }
    }

    public function test_change_mic_mode_refuses_a_mode_that_is_not_a_whole_number(): void
    {
        foreach ($this->badModes() as $label => $mode) {
            [$owner, $roomId] = $this->ownerWithRoom();

            $this->postJson('api/rooms/change-mic-mode', ['mode' => $mode, 'owner_id' => $owner->id])
                ->assertStatus(404);

            $this->assertEquals(1, DB::table('rooms')->where('id', $roomId)->value('mode'), "mode {$label} was written");
        }
    }

    public function test_a_digit_string_and_an_integer_still_pass(): void
    {
        $this->assertFalse(RoomModeService::isBlocked(2));
        $this->assertFalse(RoomModeService::isBlocked('2'));
        $this->assertTrue(RoomModeService::isBlocked('02'));
        $this->assertTrue(RoomModeService::isBlocked(''));
        $this->assertTrue(RoomModeService::isBlocked(null));
        $this->assertTrue(RoomModeService::isBlocked(-1));

        [$owner, $roomId] = $this->ownerWithRoom();
        $this->post("api/rooms/{$owner->id}/edit", ['mode' => '2', 'type' => 'audio'])->assertStatus(200);
        $this->assertEquals(2, DB::table('rooms')->where('id', $roomId)->value('mode'));
    }
}
