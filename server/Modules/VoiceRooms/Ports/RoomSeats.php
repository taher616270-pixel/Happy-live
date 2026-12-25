<?php

namespace Modules\VoiceRooms\Ports;

/**
 * PORT (voice rooms): who sits on the mic seats of a room and who is inside it now, for a feature that
 * answers about a room without reading the room tables.
 */
interface RoomSeats
{
    /**
     * The users on the mic seats of room $roomId now, in seat order. Empty when the room is closed or unknown.
     * avatar is an absolute https URL; location is the seat index the room shows (0 = first seat).
     *
     * @return list<array{uid: int, nickname: string, avatar: string, location: int}>
     */
    public function seated(string $roomId): array;

    /** Whether user $userId is inside room $roomId now, on a seat or listening. */
    public function isInRoom(string $roomId, int $userId): bool;

    /** Whether user $userId is the owner of room $roomId or one of its admins (whatever powers the owner gave him). */
    public function isManager(string $roomId, int $userId): bool;
}
