<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\VoiceRooms\Repositories\Room\RoomRepo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regression guard for the 2026-09-02 ambiguous-column bug in the rooms
 * "nearby" filter: RoomRepo::all()'s 'nearby' case ran
 *   selectRaw('*, (haversine distance) AS distance, ...')
 *       ->join('users as owner', 'rooms.uid', '=', 'owner.id')
 * The bare, unqualified `*` selects every column from BOTH `rooms` and the
 * joined `owner` (users) table. rooms and users share column names — id,
 * created_at, updated_at, game_id — so the duplicate keys collapse on
 * hydration and the LATER (owner/users) value silently overwrites the
 * room's own: every "nearby" Room model came back with $room->id/created_at/
 * updated_at/game_id equal to its OWNER's values, not the room's. No SQL
 * error was raised (MySQL allows a bare `*` across a join); the corruption
 * was silent.
 *
 * Fix: qualify the select with the base table (`rooms.*`), matching every
 * sibling implementation of this same distance query elsewhere in the code
 * that already does it correctly.
 */
class RoomNearbyOwnerColumnCollisionTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rooms', 'users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeOwner(float $lat, float $long): User
    {
        return $this->makeUser(['lat' => $lat, 'long' => $long]);
    }

    /** Room has no HasFactory trait; insert the row directly (mirrors RoomFactory's required columns). */
    private function makeRoom(User $owner, string $createdAt): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'uid'               => $owner->id,
            'numid'             => (string) random_int(1000000, 9999999),
            'room_name'         => 'QA-Room-' . uniqid(),
            'type'              => 'audio',
            'room_status'       => 1,
            'count_room_socket' => 5,
            'top_room'          => 1,
            'created_at'        => $createdAt,
            'updated_at'        => $createdAt,
        ]);

        return Room::find($id);
    }

    private function callNearby(User $searcher): \Illuminate\Pagination\LengthAwarePaginator
    {
        $request = Request::create('/rooms', 'GET', ['filter' => 'nearby']);
        $request->setUserResolver(fn () => $searcher);

        return (new RoomRepo(new Room()))->all($request);
    }

    public function test_nearby_room_id_is_not_overwritten_by_owner_user_id(): void
    {
        $owner = $this->makeOwner(30.05, 31.23);
        $room = $this->makeRoom($owner, '2025-05-05 05:05:05');

        // The owner's id must differ from the room's id for this test to be
        // meaningful (otherwise a collision would be invisible by accident).
        $this->assertNotSame($owner->id, $room->id, 'Fixture bug: owner id and room id coincide.');

        $searcher = $this->makeUser(['lat' => 30.0, 'long' => 31.0]);
        $result = $this->callNearby($searcher);

        $this->assertSame(1, $result->total());
        $hydrated = $result->items()[0];

        $this->assertSame(
            $room->id,
            $hydrated->id,
            "The room's own id must survive the owner join (got owner-id leakage: {$hydrated->id})."
        );
        $this->assertSame($room->uid, $owner->id, 'Sanity: room.uid really is the owner id.');
        $this->assertSame(
            '2025-05-05 05:05:05',
            (string) $hydrated->created_at,
            "The room's own created_at must survive the owner join, not the owner's created_at."
        );
    }

    public function test_nearby_orders_by_distance_and_keeps_each_rooms_identity(): void
    {
        $closeOwner = $this->makeOwner(30.01, 31.01);
        $farOwner = $this->makeOwner(40.00, 45.00);

        $closeRoom = $this->makeRoom($closeOwner, '2025-05-05 05:05:05');
        $farRoom = $this->makeRoom($farOwner, '2025-06-06 06:06:06');

        $searcher = $this->makeUser(['lat' => 30.0, 'long' => 31.0]);
        $result = $this->callNearby($searcher);

        $this->assertSame(2, $result->total());
        [$first, $second] = $result->items();

        $this->assertSame($closeRoom->id, $first->id, 'The closer room must sort first.');
        $this->assertSame($farRoom->id, $second->id, 'The farther room must sort second.');
        $this->assertLessThan($second->distance, $first->distance, 'Distances must be ascending.');
    }
}
