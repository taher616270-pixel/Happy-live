<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Contracts\RoomBackgroundSource;

/** Bound by the voice rooms when the room-backgrounds add-on is not installed: the room has no owner backgrounds and refuses to apply one. */
final class NullRoomBackgroundSource implements RoomBackgroundSource
{
    public function ownedBy(int $userId): array
    {
        return [];
    }

    public function applyToRoom(int $roomId, ?int $backgroundId): ?string
    {
        return $backgroundId === null ? '' : null;
    }

    public function current(int $roomId): ?string
    {
        return null;
    }
}
