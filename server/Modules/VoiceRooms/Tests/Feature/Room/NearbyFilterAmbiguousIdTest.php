<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#370: GET /api/rooms?filter=nearby returned
 * HTTP 500 -- "SQLSTATE[23000]: ... 1052 Column 'id' in field list is
 * ambiguous". Modules\VoiceRooms\Domain\Repositories\RoomRepository::all()'s base select
 * (~line 245) listed bare column names ('id', 'uid', ...), and the 'nearby'
 * case joins `users as owner` -- once that join is active, an unqualified
 * `id` matches both `rooms.id` and `owner.id`, and MySQL refuses to guess.
 * The final `orderByDesc('id')` tiebreaker added in #363 (every filter
 * branch runs it) is ambiguous for the exact same reason under this same
 * join.
 *
 * This is a different class from the one
 * tests/Feature/Regression/RoomNearbyOwnerColumnCollisionTest.php guards
 * (Modules\VoiceRooms\Repositories\Room\RoomRepo, a legacy repository) -- that test does
 * not exercise this bug at all. This test hits the real HTTP endpoint the
 * app actually serves, through the real service chain
 * (RoomController::index -> RoomRepoService::getAllRooms ->
 * RoomRepository::all), which is the only way to prove the specific SQL
 * this stage of the pipeline builds does not collide.
 */
class NearbyFilterAmbiguousIdTest extends TestCase
{
    // The rooms this test inserts used to stay in the database: every run made the NEXT run's page one fuller until the
    // far room fell off it and the ordering assertion failed on a database that other tests had also filled. They roll back.
    use DatabaseTransactions;

    private function makeOwner(string $lat, string $long): User
    {
        return User::factory()->create(['lat' => $lat, 'long' => $long]);
    }

    /** Room has no HasFactory trait; insert the row directly. */
    private function makeRoom(User $owner): Room
    {
        $id = DB::table('rooms')->insertGetId([
            'uid' => $owner->id,
            'numid' => (string) random_int(1000000, 9999999),
            'room_name' => 'QA-370-' . uniqid(),
            'room_status' => 1,
            'type' => 'audio',
            // pin=1 bypasses the whereHas('roomVisitors')->orWhere('pin', 1)
            // gate: a paginate() call with zero matching rows short-circuits
            // on the COUNT query alone and never actually runs the full
            // SELECT column list, which is exactly where the ambiguous `id`
            // lives -- a fixture with no matching rows would pass even
            // against the broken code.
            'pin' => 1,
            'count_room_socket' => 0,
            'top_room' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Room::findOrFail($id);
    }

    public function test_nearby_filter_does_not_return_an_ambiguous_column_sql_error(): void
    {
        $owner = $this->makeOwner('30.05', '31.23');
        $this->makeRoom($owner);

        $searcher = $this->makeOwner('30.00', '31.00');
        Sanctum::actingAs($searcher);

        $response = $this->getJson('/api/rooms?filter=nearby');

        $response->assertStatus(200);
        $this->assertStringNotContainsString(
            'ambiguous',
            strtolower($response->getContent()),
            'The nearby filter must not surface a SQL ambiguous-column error.'
        );
    }

    public function test_nearby_filter_orders_the_closer_room_first(): void
    {
        $closeOwner = $this->makeOwner('30.01', '31.01');
        $farOwner = $this->makeOwner('40.00', '45.00');

        $closeRoom = $this->makeRoom($closeOwner);
        $farRoom = $this->makeRoom($farOwner);

        $searcher = $this->makeOwner('30.00', '31.00');
        Sanctum::actingAs($searcher);

        // however many rooms other tests left behind, the listing is paginated: walk the pages so both rooms are found
        $ids = $this->nearbyIdsAcrossPages();

        $this->assertContains($closeRoom->id, $ids);
        $this->assertContains($farRoom->id, $ids);
        $this->assertSame(
            array_search($closeRoom->id, $ids, true) < array_search($farRoom->id, $ids, true),
            true,
            'The closer room must sort before the farther one.'
        );
    }

    /** @return list<int> the room ids of /api/rooms?filter=nearby in listing order, over every page */
    private function nearbyIdsAcrossPages(): array
    {
        $all = [];
        for ($page = 1; $page <= 60; $page++) {
            $json = $this->getJson('/api/rooms?filter=nearby&page=' . $page)->assertStatus(200)->json('data');
            if (empty($json)) {
                break;
            }
            foreach ($json as $row) {
                $all[] = (int) $row['id'];
            }
        }

        return $all;
    }

    public function test_the_closer_room_still_sorts_first_when_the_database_is_crowded(): void
    {
        // twelve rooms nearer than the far one (more than a page): the far room is on page two, the order must still hold
        $near = [];
        for ($i = 0; $i < 12; $i++) {
            $near[] = $this->makeRoom($this->makeOwner('30.0' . ($i % 9 + 1), '31.0' . ($i % 9 + 1)))->id;
        }
        $far = $this->makeRoom($this->makeOwner('40.00', '45.00'))->id;
        Sanctum::actingAs($this->makeOwner('30.00', '31.00'));

        $ids = $this->nearbyIdsAcrossPages();

        $this->assertContains($far, $ids, 'the far room is listed (on a later page)');
        foreach ($near as $id) {
            $this->assertLessThan(array_search($far, $ids, true), array_search($id, $ids, true), "room $id is nearer than the far one");
        }
    }
}
