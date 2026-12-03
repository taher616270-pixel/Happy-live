<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * The only coverage of `api/users/v2/{id}` -> `data.room`: the room card a user's profile carries. It lives with the rooms (moved here from the wallet's
 * U3 test, which only borrowed it).
 */
class V2UserResourceCarriesTheRoomsCardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    public function test_the_v2_user_resource_carries_the_rooms_card(): void
    {
        $owner = User::factory()->create();
        Room::create([
            'uid' => $owner->id, 'numid' => \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid(), 'room_name' => 'V2-CARD-ROOM',
            'room_status' => 1, 'type' => 'audio', 'room_type' => '', 'pin' => 1,
        ]);
        Sanctum::actingAs(User::factory()->create());

        $room = $this->getJson("api/users/v2/{$owner->id}")->assertOk()->json('data.room');

        $this->assertSame('V2-CARD-ROOM', $room['room_name']);
        $this->assertSame($owner->id, $room['uid']);
        $this->assertArrayHasKey('is_live', $room);
    }

    public function test_a_user_with_no_room_carries_an_empty_card(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $room = $this->getJson("api/users/v2/{$owner->id}")->assertOk()->json('data.room');

        $this->assertNull($room['id'], 'no room id');
        $this->assertNull($room['room_name']);
        $this->assertFalse($room['is_live']);
        $this->assertSame($owner->id, $room['uid'], 'the card still names the person');
    }
}
