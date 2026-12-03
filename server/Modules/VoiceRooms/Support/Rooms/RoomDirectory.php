<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

/**
 * PORT RoomDirectory (R2): the voice rooms the base only ever NAMES or LISTS - which owners have a room open now (the
 * "followed users on air" list), the picture of a room a share push shows, and the room half of the app's merged search.
 * The base asks; the voice rooms feature answers and shapes the rows. Ids and plain arrays cross this line, never a Room
 * model. Without the feature the base binds {@see NullRoomDirectory}: no room is open, no room exists, the search finds none.
 */
interface RoomDirectory
{
    /**
     * Owner user ids of the rooms that are open now (room_status 1 and is_afk 1, as the follow lists always asked).
     *
     * @return list<int>
     */
    public function openRoomOwnerIds(): array;

    /**
     * What a room-share push shows. null = no such room (the caller stops); otherwise the room's picture (its cover, else its
     * generated image), or null when it has neither.
     *
     * @return array{image: ?string}|null
     */
    public function shareCard(int $roomId): ?array;

    /**
     * The state of the room's latest PK battle while it is still running: the battle's status, or 0 when there is none or it has ended.
     */
    public function activePkStatus(int $roomId): int;

    /**
     * Rooms matching the keywords for the merged search (v1), already shaped as the API rows (RoomSearchResource).
     *
     * @return list<array<string, mixed>>
     */
    public function searchRooms(int $userId, string $keywords): array;

    /**
     * Same for the v2 search: rooms of the blocked users (either direction) are left out.
     *
     * @param  list<int|string>  $blockedUserIds
     * @return list<array<string, mixed>>
     */
    public function searchRoomsV2(int $userId, string $keywords, array $blockedUserIds): array;

    /**
     * The rooms the given owners have, shaped as the API answers them (a resource collection the caller hands to the response);
     * a base without the voice rooms has none: [].
     *
     * @param  list<int|string>  $ownerIds
     */
    public function ownersRooms(\Illuminate\Http\Request $request, array $ownerIds): mixed;
}
