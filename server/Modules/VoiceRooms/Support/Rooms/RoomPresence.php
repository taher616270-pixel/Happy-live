<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

/**
 * PORT RoomPresence (B3): who is in which voice room, as the base needs to know it to throw a banned user out of it.
 *
 * The base (BanEnforcer, the ban panel action) decides WHO must leave and what the engine is told; the voice rooms
 * feature answers WHERE he is and does the room-side work (free the seat, take the visitor row, close his room). Ids
 * only cross this line, never a Room model. The base without the rooms feature gets {@see NullRoomPresence}: nobody is
 * anywhere and every action is a no-op.
 *
 * Actions throw on failure: the caller runs each one as an isolated step, counts the failure and retries the sweep.
 */
interface RoomPresence
{
    /**
     * Every room he is in: visitor rows, seat rows, his own live rooms (all of his own when $everyOwnRoom), and the one
     * $nowRoomUid (users.now_room_uid) names. That column holds rooms.id on the voice path and the owner's id on the
     * live path, so both readings are tried. Only rooms that still exist.
     *
     * @return list<int>
     */
    public function roomIdsOf(int $userId, int $nowRoomUid = 0, bool $everyOwnRoom = false): array;

    /**
     * Rooms where he holds a seat.
     *
     * @return list<int>
     */
    public function seatRoomIds(int $userId): array;

    /**
     * Rooms he is a visitor of, plus $extraRoomId when given; only rooms that still exist.
     *
     * @return list<int>
     */
    public function visitingRoomIds(int $userId, int $extraRoomId = 0): array;

    /** The room $nowRoomUid points at, or 0 (the latest entry of his that matches it names the room). */
    public function currentRoomId(int $userId, int $nowRoomUid): int;

    /**
     * Rooms he entered since $since (a live media token can still rejoin them).
     *
     * @return list<int>
     */
    public function enteredRoomIdsSince(int $userId, \DateTimeInterface $since): array;

    /**
     * Everybody in the room: visitors and seat holders.
     *
     * @return list<int>
     */
    public function userIdsIn(int $roomId): array;

    /**
     * Visitors of the room other than $exceptUserId.
     *
     * @return list<int>
     */
    public function visitorIdsOf(int $roomId, int $exceptUserId = 0): array;

    /** The owner's user id, or null when there is no such room. */
    public function ownerIdOf(int $roomId): ?int;

    public function freeSeat(int $userId, int $roomId): void;

    public function removeVisitor(int $userId, int $roomId): void;

    /** Close the room for everybody in it (visitor rows gone, their current-room marker cleared). */
    public function closeRoom(int $roomId): void;
}
