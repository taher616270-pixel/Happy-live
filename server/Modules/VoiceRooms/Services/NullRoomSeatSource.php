<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Contracts\RoomSeatSource;

/** Bound by the voice rooms until a feature that sells seats binds the real source: a room has no seat of its own. */
final class NullRoomSeatSource implements RoomSeatSource
{
    public function current(int $roomId): ?array
    {
        return null;
    }

    public function currentMany(array $roomIds): array
    {
        return [];
    }
}
