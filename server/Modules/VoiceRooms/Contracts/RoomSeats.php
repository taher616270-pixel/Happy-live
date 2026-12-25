<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

use Modules\VoiceRooms\Entities\Room;

/**
 * PORT (whoever scores or splits a room by its seats -> the voice rooms): who sits on which seat of a room, and whether a seat is locked. The real-time kit holds the seats (the app
 * takes a seat on the engine and never calls this server); the rooms answer from it, and from their own `rooms.microphone` column only when the engine
 * cannot answer. The asker reads no seat column and talks to no engine.
 */
interface RoomSeats
{
    /**
     * @return array<int,int> [seat position => user id], occupied seats only (position 0 is the owner's seat)
     */
    public function occupants(Room $room): array;

    /** Who sits on this seat, or null when it is empty (or nobody can say). */
    public function occupantAt(Room $room, int $position): ?int;

    /** Whether the seat is locked (closed to anyone taking it); false when nobody can say. */
    public function isLocked(Room $room, int $position): bool;

    /** The seats as the rooms' own column keeps them (what a PK round writes down when it starts), or null when the room has none. */
    public function snapshot(Room $room): ?string;
}
