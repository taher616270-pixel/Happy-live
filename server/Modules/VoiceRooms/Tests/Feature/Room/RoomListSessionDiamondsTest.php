<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Support\RoomRank;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * RoomResource exposes `session` and `giftPrice` from Room::getSessionStringAttribute(),
 * which reads rooms.target_lifetime_diamonds (the figure beside the cup on every
 * room card and in the room header - see the accessor's own docblock). The room
 * list's base select() in RoomRepository::all() never listed that column, so the
 * attribute was never hydrated and every room card read 0 regardless of how many
 * diamonds the room actually earned. #372.
 */
class RoomListSessionDiamondsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('requires the MySQL test database');
        }

        foreach (['users', 'rooms'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` missing");
            }
        }

        Cache::flush();
        config(['rooms.shared_cache_enabled' => false]);
    }

    public function test_room_list_reports_the_rooms_real_diamond_total_not_zero(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $room = Room::create([
            'uid'                      => $owner->id,
            'numid'                    => 919191,
            'room_name'                => 'QA Diamonds Room',
            'type'                     => 'audio',
            'room_status'              => 1,
            'room_pass'                => '',
            'pin'                      => 1,
            'target_lifetime_diamonds' => 543210,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        // the figure on the card is the room rank of the month (11-15), not the column
        RoomRank::rebuild((int) $room->id, 543210.0);

        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/rooms');

        $response->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $room->id);

        $this->assertNotNull($row, 'the seeded room did not come back in the list');
        $this->assertNotSame('0', $row['session'], 'session must reflect target_lifetime_diamonds, not read as 0');
        $this->assertNotSame('0', $row['giftPrice'], 'giftPrice must reflect target_lifetime_diamonds, not read as 0');
    }

    /**
     * GET /api/rooms/mine -> RoomController::mine() -> RoomRepoService::getAllMine()
     * -> RoomRepository::mine() -> baseRoomQueryMyMine(). Same missing-column bug,
     * different select() list.
     */
    public function test_my_rooms_reports_the_rooms_real_diamond_total_not_zero(): void
    {
        $this->seedBackground();

        $owner = User::factory()->create();

        $room = Room::create([
            'uid'                      => $owner->id,
            'numid'                    => 919192,
            'room_name'                => 'QA Mine Diamonds Room',
            'type'                     => 'audio',
            'room_status'              => 1,
            'room_pass'                => '',
            'type'                     => 'audio',
            'pin'                      => 1,
            'target_lifetime_diamonds' => 123450,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        // the figure on the card is the room rank of the month (11-15), not the column
        RoomRank::rebuild((int) $room->id, 123450.0);

        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/rooms/mine');

        $response->assertOk();

        $audio = $response->json('data.audio');

        $this->assertNotEmpty($audio, 'the owner\'s own audio room did not come back');
        $this->assertNotSame('0', $audio['session'], 'session must reflect target_lifetime_diamonds, not read as 0');
        $this->assertNotSame('0', $audio['giftPrice'], 'giftPrice must reflect target_lifetime_diamonds, not read as 0');
    }

    /**
     * GET /api/rooms/user/{id} -> RoomController::userRoom() ->
     * RoomRepoService::getUserRooms() -> RoomRepository::getUserRooms() ->
     * baseRoomQueryMine(). Same missing-column bug, fourth select() list.
     */
    public function test_user_room_by_id_reports_the_rooms_real_diamond_total_not_zero(): void
    {
        $this->seedBackground();

        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $room = Room::create([
            'uid'                      => $owner->id,
            'numid'                    => 919194,
            'room_name'                => 'QA User Diamonds Room',
            'type'                     => 'audio',
            'room_status'              => 1,
            'room_pass'                => '',
            'type'                     => 'audio',
            'pin'                      => 1,
            'target_lifetime_diamonds' => 456780,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);

        // the figure on the card is the room rank of the month (11-15), not the column
        RoomRank::rebuild((int) $room->id, 456780.0);

        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/rooms/user/' . $owner->id);

        $response->assertOk();

        $audio = $response->json('data.audio');

        $this->assertNotEmpty($audio, 'the target user\'s audio room did not come back');
        $this->assertNotSame('0', $audio['session'], 'session must reflect target_lifetime_diamonds, not read as 0');
        $this->assertNotSame('0', $audio['giftPrice'], 'giftPrice must reflect target_lifetime_diamonds, not read as 0');
    }

    private function seedBackground(): void
    {
        // RoomController::mine()/getAllLiveRooms()/userRoom() all read the
        // backgrounds table unconditionally for their default_background -
        // need a row or they null-deref before ever reaching the repository.
        if (Schema::hasTable('backgrounds')) {
            DB::table('backgrounds')->insert([
                'img' => 'bg/qa.png', 'enable' => 1, 'use_count' => 0, 'sort' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
