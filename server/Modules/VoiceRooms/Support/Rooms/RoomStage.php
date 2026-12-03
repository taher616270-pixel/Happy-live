<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

/**
 * PORT RoomStage: the room as a place a feature plays inside (the lucky box): find it, name it on a banner or an admin list, send a
 * frame into it, hang a relation on its model. The feature never names the voice rooms feature: it asks this port. Only ids, plain
 * arrays and small objects cross the line. The base without the voice rooms binds {@see NullRoomStage}: there is no room to find, so
 * nothing can be thrown into one.
 */
interface RoomStage
{
    /**
     * The room a feature that lives inside a room (the lucky box) throws something into: matched by its owner's id ($uid) and/or its id,
     * the two conditions OR'd. null = no such room (or no rooms feature). Only ids cross this line.
     *
     * @return object{id: int, uid: int}|null
     */
    public function findRoom(?string $uid, int|string|null $id): ?object;

    /**
     * The "room" block a banner about this room carries (id, owner uid and public id, name, session, cover, background, mode, type);
     * [] when there is no such room.
     *
     * @return array<string, mixed>
     */
    public function bannerCard(int $roomId): array;

    /**
     * What an admin list shows for each room: its name, cover path and the panel page of the room.
     *
     * @param  list<int|string>  $roomIds
     * @return array<int, array{name: ?string, cover: ?string, url: string}>
     */
    public function roomCards(array $roomIds): array;

    /**
     * The ids of the rooms whose owner belongs to one of the countries, as a subquery for whereIn() (or [] when there are no rooms).
     *
     * @param  list<int|string>  $countryIds
     */
    public function roomIdsOwnedIn(array $countryIds): \Illuminate\Contracts\Database\Query\Builder|array;

    /** The class of the room model, so a feature that hangs a relation on it registers it without naming the rooms feature; null without the feature. */
    public function modelClass(): ?string;

    /** One ready-encoded frame into the room, from $userId (the room_frames queue). */
    public function sendFrame(int $roomId, int $userId, string $frame): void;
}
