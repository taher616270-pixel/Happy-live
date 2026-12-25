<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\VoiceRooms\Contracts\RoomSeats;
use Modules\VoiceRooms\Contracts\StreamEngine;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * Who sits on which seat of a room is answered by one port, from the real-time kit (the app takes a seat on the engine and never calls this server).
 * The room-PK add-on asks the port and reads no seat column of the rooms. Only when the engine cannot answer does the port read the rooms' own
 * `rooms.microphone` column, and it is the rooms who do (the column is theirs).
 */
class RoomSeatsPortTest extends TestCase
{
    private function room(?string $microphone): Room
    {
        $room = new Room();
        $room->id = random_int(500000, 599999);
        $room->setRawAttributes(['id' => $room->id, 'microphone' => $microphone], true);

        return $room;
    }

    private function engineSays(?array $answer): void
    {
        $engine = Mockery::mock(StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->andReturn($answer);
        $this->app->instance(StreamEngine::class, $engine);
    }

    public function test_the_occupants_are_the_seats_the_engine_holds(): void
    {
        $this->engineSays(['seats' => [
            ['seat_index' => 0, 'occupant_identity' => '11'],
            ['seat_index' => 3, 'occupant_identity' => '33'],
            ['seat_index' => 4, 'occupant_identity' => null],
        ]]);

        $this->assertSame([0 => 11, 3 => 33], app(RoomSeats::class)->occupants($this->room(',0,0,0,0,0,0,0,0,0')));
    }

    public function test_without_an_engine_answer_the_rooms_own_column_answers(): void
    {
        $this->engineSays(null);

        $this->assertSame([0 => 11, 2 => 22], app(RoomSeats::class)->occupants($this->room('11#1,0,22#1,0')));
    }

    public function test_a_kit_that_throws_is_the_column_and_is_logged_not_an_exception(): void
    {
        $engine = Mockery::mock(StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->andThrow(new \RuntimeException('kit down'));
        $this->app->instance(StreamEngine::class, $engine);
        Log::shouldReceive('warning')->once()->withArgs(fn (string $m, array $c) => str_contains($m, 'the rooms column answers') && str_contains($c['reason'], 'kit down'));

        $this->assertSame([0 => 11, 2 => 22], app(RoomSeats::class)->occupants($this->room('11#1,0,22#1,0')));
    }

    public function test_a_kit_that_did_not_answer_is_asked_once_in_the_seconds_that_follow_not_once_per_read(): void
    {
        $engine = Mockery::mock(StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->once()->andThrow(new \RuntimeException('kit down'));
        $this->app->instance(StreamEngine::class, $engine);
        Log::shouldReceive('warning')->once();
        $first = $this->room('11#1,0,22#1,0');
        $again = new Room();
        $again->setRawAttributes(['id' => $first->id, 'microphone' => '11#1,0,22#1,0'], true);

        $this->assertSame([0 => 11, 2 => 22], app(RoomSeats::class)->occupants($first));
        $this->assertSame([0 => 11, 2 => 22], app(RoomSeats::class)->occupants($again), 'a kit that is down is not waited on again for the next read of the room');
    }

    public function test_an_answer_the_kit_gave_is_kept_for_the_next_read_of_the_same_room(): void
    {
        $engine = Mockery::mock(StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->once()->andReturn(['seats' => [['seat_index' => 2, 'occupant_identity' => '7']]]);
        $this->app->instance(StreamEngine::class, $engine);
        $first = $this->room('9#1');
        $again = new Room();
        $again->setRawAttributes(['id' => $first->id, 'microphone' => '9#1'], true);

        $this->assertSame([2 => 7], app(RoomSeats::class)->occupants($first));
        $this->assertSame([2 => 7], app(RoomSeats::class)->occupants($again), 'a second room object of the same room does not ask the kit again');
    }

    public function test_the_snapshot_is_the_raw_column_not_the_relation(): void
    {
        $this->assertSame('11#1,0,22#1', app(RoomSeats::class)->snapshot($this->room('11#1,0,22#1')));
    }

    public function test_the_engine_is_asked_once_per_room_object(): void
    {
        $engine = Mockery::mock(StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->once()->andReturn(['seats' => [['seat_index' => 1, 'occupant_identity' => '5']]]);
        $this->app->instance(StreamEngine::class, $engine);
        $room = $this->room(null);
        $port = app(RoomSeats::class);

        $port->occupants($room);
        $this->assertSame([1 => 5], $port->occupants($room));
    }

    public function test_a_seat_is_occupied_or_locked_as_the_engine_says(): void
    {
        $this->engineSays(['seats' => [
            ['seat_index' => 2, 'occupant_identity' => '22', 'locked' => false],
            ['seat_index' => 3, 'occupant_identity' => null, 'locked' => true],
        ]]);
        $room = $this->room(null);
        $port = app(RoomSeats::class);

        $this->assertSame(22, $port->occupantAt($room, 2));
        $this->assertNull($port->occupantAt($room, 3));
        $this->assertTrue($port->isLocked($room, 3));
        $this->assertFalse($port->isLocked($room, 2));
        $this->assertFalse($port->isLocked($room, 7), 'a seat the engine does not list is not locked');
    }
}
