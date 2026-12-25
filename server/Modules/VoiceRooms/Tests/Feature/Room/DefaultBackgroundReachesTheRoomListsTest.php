<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Support\DefaultRoomBackground;
use Tests\TestCase;

/**
 * The room lists show the default background in a room without one of its own: the picture the admin set in the rooms' settings (`default_room_background`),
 * else the one that ships with the rooms, through one reader with one cache that the admin's change drops. No add-on is asked: nothing here installs the
 * room backgrounds store.
 */
class DefaultBackgroundReachesTheRoomListsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DefaultRoomBackground::forget();
        config(['rooms.shared_cache_enabled' => false]);
    }

    private function setDefault(?string $path): void
    {
        // the way the panel saves it: through the model, then the configs cache is dropped
        if ($path === null) {
            Config::where('name', 'default_room_background')->get()->each->delete();
        } else {
            Config::updateOrCreate(['name' => 'default_room_background'], ['value' => $path]);
        }
        Cache::forget('all_configs');
        DefaultRoomBackground::forget();
    }

    private function room(): Room
    {
        $owner = User::factory()->create();

        return Room::create(['uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA default bg', 'type' => 'audio', 'room_status' => 1, 'room_pass' => '', 'pin' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function backgroundOf(string $url, int $roomId): mixed
    {
        $data = $this->getJson($url)->assertOk()->json('data');
        $rows = isset($data['data']) ? $data['data'] : (array_is_list((array) $data) ? $data : [$data]);
        foreach ($rows as $row) {
            if ((int) ($row['id'] ?? 0) === $roomId) {
                return $row['room_background'] ?? null;
            }
            if (isset($row['audio']['id']) && (int) $row['audio']['id'] === $roomId) {
                return $row['audio']['room_background'] ?? null;
            }
        }
        $this->fail("room {$roomId} not in the answer of {$url}");
    }

    public function test_the_list_shows_the_default_in_a_room_without_a_background_of_its_own(): void
    {
        $this->setDefault('images/zz-default-bg-a.png');
        $room = $this->room();
        Sanctum::actingAs(User::factory()->create());

        $this->assertSame('images/zz-default-bg-a.png', $this->backgroundOf('/api/rooms', $room->id));
    }

    public function test_with_no_default_set_the_list_shows_the_picture_that_ships_with_the_rooms(): void
    {
        $this->setDefault(null);
        $room = $this->room();
        Sanctum::actingAs(User::factory()->create());

        $shown = $this->backgroundOf('/api/rooms', $room->id);

        $this->assertSame(DefaultRoomBackground::shipped(), $shown);
        $this->assertStringEndsWith('images/room-defaults/background.webp', (string) $shown);
    }

    public function test_my_room_and_a_users_room_show_it_too(): void
    {
        $this->setDefault('images/zz-default-bg-b.png');
        $room = $this->room();
        Sanctum::actingAs(User::find($room->uid));

        $mine = $this->getJson('/api/rooms/mine')->assertOk()->json('data.audio');
        $this->assertSame('images/zz-default-bg-b.png', $mine['room_background'] ?? null, 'rooms/mine');
        $theirs = $this->getJson('/api/rooms/user/' . $room->uid)->assertOk()->json();
        $this->assertStringContainsString('images/zz-default-bg-b.png', json_encode($theirs, JSON_UNESCAPED_SLASHES), 'rooms/user/{id}');
    }

    public function test_the_admin_changing_or_removing_the_default_is_seen_at_once_not_after_the_cache_runs_out(): void
    {
        $this->setDefault('images/zz-default-bg-1.png');
        $this->assertSame('images/zz-default-bg-1.png', DefaultRoomBackground::get());
        $this->assertSame('images/zz-default-bg-1.png', DefaultRoomBackground::get(), 'read from the cache the second time');

        $this->setDefault('images/zz-default-bg-2.png');
        $this->assertSame('images/zz-default-bg-2.png', DefaultRoomBackground::get(), 'changed');

        $this->setDefault(null);
        $this->assertSame(DefaultRoomBackground::shipped(), DefaultRoomBackground::get(), 'removed: the picture that ships with the rooms');
    }
}
