<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

use Modules\VoiceRooms\Support\Rooms\RoomDirectory;

/** a base without the voice rooms feature: no room is open, none exists, the search finds none. */
final class NullRoomDirectory implements RoomDirectory
{
    public function openRoomOwnerIds(): array
    {
        return [];
    }

    public function shareCard(int $roomId): ?array
    {
        return null;
    }

    public function activePkStatus(int $roomId): int
    {
        return 0;
    }

    public function searchRooms(int $userId, string $keywords): array
    {
        return [];
    }

    public function searchRoomsV2(int $userId, string $keywords, array $blockedUserIds): array
    {
        return [];
    }

    public function ownersRooms(\Illuminate\Http\Request $request, array $ownerIds): mixed
    {
        return [];
    }
}
