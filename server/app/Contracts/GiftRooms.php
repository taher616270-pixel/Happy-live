<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Support\Gifts\GiftRoom;

/**
 * PORT GiftRooms - what the code that sends a gift asks of the feature that owns the place the gift goes to (an audio room, a live stream), without
 * naming a Room: find the place, grow its running totals, hand its jobs and its frames to the owner. Ids and plain values cross this line
 * ({@see GiftRoom}), never a Room model. The owner binds the real one (a feature that owns another kind of place wraps the binding and answers its own
 * ids only); a base without any gets {@see \App\Support\NullPorts\NullGiftRooms}:
 * no room exists, so a room gift is refused with "room does not exist" exactly as a gift to a missing room always was (a gift on a
 * moment or a reel needs no room and is untouched).
 *
 * What the add-ons that live INSIDE a room do for a gift (the room target, the boom, the PK, the charisma) is not asked here: they
 * listen to the events the gift send fires, so the sender never names them either.
 *
 * Every lookup and every write on an id carries the KIND of what the id names ({@see KIND_ROOM} by default): the live feature answers a
 * stream only when the kind says so, so a number that is a room id and also a stream id goes to the one the sender meant. A method that
 * works on a {@see GiftRoom} reads the kind from it.
 *
 * Every method that writes does what the send always did at the same place in the same transaction: the order of the writes is the
 * order of the lock acquisition, and the callers keep it.
 */
interface GiftRooms
{
    /** an audio room (what the feature that owns the audio rooms answers) */
    public const KIND_ROOM = 'room';

    /** a live stream (what the feature that owns the live streams answers): the sender says which one he means, the number alone never decides */
    public const KIND_LIVE = 'live';

    /**
     * The room of a normal send: by its owner's user id when given, else by its own id. null = there is none.
     * The columns read are the ones the send has always read.
     */
    public function find(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom;

    /**
     * The room of a lucky send: the same lookup, with the users on the microphones listed ({@see GiftRoom::$micPositions}).
     */
    public function findWithMics(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom;

    /**
     * The room a lucky job writes the after-the-fact history for (its owner, its PK state). null = the room is gone.
     */
    public function findForHistory(int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom;

    /**
     * The normal send: the room's session total grows by `$amount`, as a read-modify-write of the row without its observers (what the
     * send always did). `$room->session` carries the new total.
     */
    public function addSession(GiftRoom $room, int|float $amount): void;

    /** The lucky send: the same growth as one atomic increment of the row. */
    public function incrementSession(int $roomId, int|float $amount, string $kind = self::KIND_ROOM): void;

    /**
     * Re-reads the room's lifetime diamonds (the room-target add-on moves them during the send) into `$room->lifetimeDiamonds`, so
     * the frames the send ships carry the figure with this very gift in it.
     */
    public function refreshLifetime(GiftRoom $room): void;

    /**
     * After a normal gift was written: the room-side jobs it owes (the room's coins board, the room's level), queued after the commit
     * under the guard that keeps a failed queue from starving the callbacks after it.
     */
    public function giftSettled(GiftRoom $room, int $senderId, int|float $total): void;

    /** The lucky host cut: `$coins` on the room's top-users board for the sender. */
    public function creditTopUser(int $roomId, int $userId, int|float $coins, string $kind = self::KIND_ROOM): void;

    /** The lucky combo: the room's level climbs with `$total`. */
    public function levelUp(int $roomId, int|float $total, string $kind = self::KIND_ROOM): void;

    /**
     * The names of rooms by id, for a report that lists rooms by number; an id with no room is absent.
     *
     * @param  iterable<int|string>  $roomIds
     * @return array<int, string>  room id => name
     */
    public function names(iterable $roomIds, string $kind = self::KIND_ROOM): array;

    /**
     * The room a number points at: a room id when one exists, else the room of the user with that id (his own room), else null. For a
     * report that lets the admin type either.
     */
    public function resolveId(int $number, string $kind = self::KIND_ROOM): ?int;

    /**
     * Publishes frames to everyone in the room, from the sender, on the worker queue (the owner's own frame job).
     *
     * @param  list<string>  $frames  JSON frames
     */
    public function publish(int $roomId, int $senderId, array $frames, string $kind = self::KIND_ROOM): void;
}
