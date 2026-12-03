<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

use Modules\VoiceRooms\Support\Rooms\RoomPresence;

/**
 * a base without the voice rooms feature: nobody is in a room, so there is nobody to take out of one.
 *
 * KNOWN LIMIT (#360): the live broadcast still shares rooms/room_visitors with the voice rooms (the rooms' stream controller),
 * so a build that runs live WITHOUT VoiceRooms is answered "nobody is anywhere" and a ban will not throw anyone out of
 * a live room. It goes away when the live broadcast is cut apart from the rooms (owner decision 2026-10-12).
 */
final class NullRoomPresence implements RoomPresence
{
    public function roomIdsOf(int $userId, int $nowRoomUid = 0, bool $everyOwnRoom = false): array
    {
        return [];
    }

    public function seatRoomIds(int $userId): array
    {
        return [];
    }

    public function visitingRoomIds(int $userId, int $extraRoomId = 0): array
    {
        return [];
    }

    public function currentRoomId(int $userId, int $nowRoomUid): int
    {
        return 0;
    }

    public function enteredRoomIdsSince(int $userId, \DateTimeInterface $since): array
    {
        return [];
    }

    public function userIdsIn(int $roomId): array
    {
        return [];
    }

    public function visitorIdsOf(int $roomId, int $exceptUserId = 0): array
    {
        return [];
    }

    public function ownerIdOf(int $roomId): ?int
    {
        return null;
    }

    public function freeSeat(int $userId, int $roomId): void
    {
    }

    public function removeVisitor(int $userId, int $roomId): void
    {
    }

    public function closeRoom(int $roomId): void
    {
    }
}
