<?php

namespace Modules\VoiceRooms\Tests\Feature\Ports;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Contracts\RoomSeats as SeatSource;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Ports\RoomSeats;
use Modules\VoiceRooms\Repositories\RoomVisitorRepository;
use Modules\VoiceRooms\Services\RoomSeatsAnswer;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\TestCase;

/**
 * A feature that answers about a room from outside it asks the rooms' port: who sits on the mic seats (in seat order, with name, picture and
 * seat), whether a user is inside, and whether he is its owner or an admin. It reads no room table. The seats come from the rooms' own seat source (here a fixed one).
 */
class RoomSeatsForOtherFeaturesTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;

    /** @param array<int,int> $occupants [seat => user id] */
    private function seatsAre(array $occupants): void
    {
        $this->app->instance(SeatSource::class, new class($occupants) implements SeatSource {
            public function __construct(private array $occupants)
            {
            }

            public function occupants(Room $room): array
            {
                return $this->occupants;
            }

            public function occupantAt(Room $room, int $position): ?int
            {
                return $this->occupants[$position] ?? null;
            }

            public function isLocked(Room $room, int $position): bool
            {
                return false;
            }

            public function snapshot(Room $room): ?string
            {
                return null;
            }
        });
    }

    /** @return array{0: list<array>, 1: int} the answer and the number of queries it made */
    private function seatedWithQueries(string $roomId): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $answer = app(RoomSeats::class)->seated($roomId);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$answer, $queries];
    }

    public function test_the_rooms_answer_the_port(): void
    {
        $this->assertInstanceOf(RoomSeatsAnswer::class, app(RoomSeats::class));
    }

    public function test_seated_is_the_seats_in_order_and_the_users_are_read_once_whatever_the_number_of_seats(): void
    {
        $owner = User::factory()->create(['name' => 'Guest 1']);
        $second = User::factory()->create(['name' => 'Guest 2']);
        $third = User::factory()->create(['name' => 'Guest 3']);
        $roomId = (string) $this->roomOwnedBy($owner);

        $this->seatsAre([4 => $third->id, 0 => $owner->id, 2 => $second->id]);
        [$three, $queriesForThree] = $this->seatedWithQueries($roomId);

        $this->assertSame([0, 2, 4], array_column($three, 'location'), 'seat order');
        $this->assertSame([$owner->id, $second->id, $third->id], array_column($three, 'uid'));
        $this->assertSame(['Guest 1', 'Guest 2', 'Guest 3'], array_column($three, 'nickname'));
        foreach ($three as $seat) {
            $this->assertSame(['uid', 'nickname', 'avatar', 'location'], array_keys($seat));
            $this->assertTrue($seat['avatar'] === '' || str_starts_with($seat['avatar'], 'http'), 'a picture is a full URL or nothing: ' . $seat['avatar']);
        }

        $this->seatsAre([0 => $owner->id]);
        [$one, $queriesForOne] = $this->seatedWithQueries($roomId);

        $this->assertCount(1, $one);
        $this->assertSame($queriesForOne, $queriesForThree, 'no query per seat');
    }

    public function test_seated_is_empty_for_a_closed_room_an_unknown_room_and_an_empty_one(): void
    {
        $owner = User::factory()->create(['name' => 'Guest 1']);
        $this->seatsAre([0 => $owner->id]);

        $closed = (string) $this->roomOwnedBy($owner, ['room_status' => 2]);
        $this->assertSame([], app(RoomSeats::class)->seated($closed));
        $this->assertSame([], app(RoomSeats::class)->seated('999999999'));
        $this->assertSame([], app(RoomSeats::class)->seated('not-a-room'));

        $open = (string) $this->roomOwnedBy($owner);
        $this->seatsAre([]);
        $this->assertSame([], app(RoomSeats::class)->seated($open));
    }

    public function test_is_in_room_while_listening_or_seated_and_not_after_leaving(): void
    {
        $owner = User::factory()->create(['name' => 'Guest 1']);
        $listener = User::factory()->create(['name' => 'Guest 2']);
        $seated = User::factory()->create(['name' => 'Guest 3']);
        $roomId = $this->roomOwnedBy($owner);
        $visitors = app(RoomVisitorRepository::class);

        $this->assertFalse(app(RoomSeats::class)->isInRoom((string) $roomId, $listener->id), 'not entered yet');

        $visitors->addVisitor($roomId, $listener->id);
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'user_id' => $seated->id, 'position' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(app(RoomSeats::class)->isInRoom((string) $roomId, $listener->id), 'listening');
        $this->assertTrue(app(RoomSeats::class)->isInRoom((string) $roomId, $seated->id), 'on a seat');

        $visitors->removeVisitor($roomId, $listener->id);
        $this->assertFalse(app(RoomSeats::class)->isInRoom((string) $roomId, $listener->id), 'left');
        $this->assertFalse(app(RoomSeats::class)->isInRoom('not-a-room', $seated->id));
    }

    public function test_a_manager_is_the_owner_or_an_admin_of_the_room_and_nobody_else(): void
    {
        $owner = User::factory()->create(['name' => 'Guest 1']);
        $admin = User::factory()->create(['name' => 'Guest 2']);
        $olderAdmin = User::factory()->create(['name' => 'Guest 3']);
        $listener = User::factory()->create(['name' => 'Guest 4']);
        $roomId = $this->roomOwnedBy($owner, ['room_admin' => '0,' . $olderAdmin->id]);
        DB::table('room_administrators')->insert(['room_id' => $roomId, 'user_id' => $admin->id, 'permissions' => json_encode(['music']), 'created_at' => now(), 'updated_at' => now()]);
        app(RoomVisitorRepository::class)->addVisitor($roomId, $listener->id);
        $port = app(RoomSeats::class);

        $this->assertTrue($port->isManager((string) $roomId, $owner->id), 'the owner');
        $this->assertTrue($port->isManager((string) $roomId, $admin->id), 'an admin, whatever his powers');
        $this->assertTrue($port->isManager((string) $roomId, $olderAdmin->id), 'an admin of the older list');
        $this->assertFalse($port->isManager((string) $roomId, $listener->id), 'somebody listening');
        $this->assertFalse($port->isManager((string) $roomId, $admin->id + 100000), 'a stranger');
        $this->assertFalse($port->isManager('999999999', $owner->id), 'no such room');
        $this->assertFalse($port->isManager('not-a-room', $owner->id));
    }
}
