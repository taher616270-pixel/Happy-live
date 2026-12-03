<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * PORT (rooms -> lucky box): "is there a lucky box in this room?" for the room lists, the room payloads and the room screen.
 * The rooms never name the lucky box feature: they ask this port. The lucky box feature binds its implementation; a base without
 * it gets NullRoomBoxPresence (no room has a box, the room payloads keep their keys with false / empty values).
 *
 * The keys the payloads carry stay as they are: have_luck_box and is_lucky_box on a room, boxes on the room screen.
 */
interface RoomBoxPresence
{
    public const ALL = 'all';

    public const FLAG = 'flag';

    public const OPEN = 'open';

    /**
     * Relations to add to a room query's with(): ALL = every box row of the room, FLAG = only the columns the flag reads,
     * OPEN = the boxes that still have a taker. Empty when the feature is off (so the query never asks for a relation that is not there).
     *
     * @return array<int|string,mixed>
     */
    public function eager(string $shape = self::ALL): array;

    /**
     * Adds the is_lucky_box column to a room query: true when the room has an active, unexhausted box that $viewerId has not picked
     * from; with a null viewer the column is the viewer-independent "the room has an active box" (the shared, cached list).
     */
    public function flagQuery(Builder|Model $rooms, ?int $viewerId): Builder;

    /** the have_luck_box key of a room payload; $room is the room row (a model, so the rooms never name the lucky box nor this port names a room class) */
    public function hasOpenBox(Model $room): bool;

    /**
     * Of $roomIds, the ids of the rooms that have an active box $viewerId has not picked from (one query).
     *
     * @param  list<int|string>  $roomIds
     * @return list<int>
     */
    public function roomsWithBoxFor(array $roomIds, ?int $viewerId): array;

    /** the boxes a viewer can pick in a room, raw (the room boom presenter's read) */
    public function boxes(int $roomId, ?int $viewerId): iterable;

    /** the "boxes" key of the room screen payload: the boxes above as the API shows them */
    public function boxesPayload(int $roomId, ?int $viewerId): mixed;
}
