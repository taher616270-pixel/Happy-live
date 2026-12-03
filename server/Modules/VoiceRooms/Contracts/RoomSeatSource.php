<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

/**
 * The seat a room wears: the open-seat and the closed-seat pictures that show on every seat of the room. The room asks this port and does not know
 * where the seat comes from (a product its owner bought, in another feature's bag); the feature that sells seats binds the real one over the Null one.
 * No answer means the room draws the general pictures (the app's, or the ones the admin set in the rooms' settings).
 */
interface RoomSeatSource
{
    /** @return array{open: string, close: string}|null the pictures on this room's seats now, or null (no seat of its own, or nobody sells seats) */
    public function current(int $roomId): ?array;

    /**
     * The same for a page of rooms, in one read: a list of rooms asks once, never once per card.
     *
     * @param  list<int>  $roomIds
     * @return array<int, array{open: string, close: string}> room id => its pictures; a room with no seat of its own is not in the answer
     */
    public function currentMany(array $roomIds): array;
}
