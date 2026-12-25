<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * N+1 guard: the room detail eager-load (RoomController::show -> findRoomForShow) issues a bounded number of queries.
 *
 *  It runs on the CI's own MySQL database (a temporary appgo_test_* per run) inside a transaction that is rolled back, like the other rooms tests.
 */
class RoomShowEagerLoadIsBoundedTest extends TestCase
{
    use DatabaseTransactions;

    // ─────────────────────────────────────────────────────────────────────────
    // (3a) Room detail eager-load (RoomController::show -> findRoomForShow) issues a
    //      BOUNDED number of queries — N+1 guard. We assert an upper bound far below
    //      what a per-relation lazy access would produce.
    // ─────────────────────────────────────────────────────────────────────────
    public function test_room_show_eager_load_query_count_is_bounded(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('the room-show query-count guard needs the CI\'s MySQL database');
        }
        $owner = User::factory()->create();
        // Room has no factory (no HasFactory): built like the other rooms tests do
        $room = Room::query()->create([
            'uid'       => $owner->id,
            'numid'     => random_int(1000000, 9999999),
            'room_name' => 'qa-show-' . uniqid(),
            'type'      => 'audio',
        ]);

        $repo = new \Modules\VoiceRooms\Domain\Repositories\RoomRepository();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $loaded = $repo->findRoomForShow($room->id);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertNotNull($loaded);
        // ~20 eager relations -> one query per relation set + the base row + counts.
        // A bounded constant (independent of row count) is the N+1 guarantee; 40 is a
        // generous ceiling that still fails loudly if relations devolve to per-row loads.
        $this->assertLessThanOrEqual(
            40,
            $queries,
            "Room detail eager-load must be bounded (N+1 guard); got {$queries} queries."
        );
    }

}
