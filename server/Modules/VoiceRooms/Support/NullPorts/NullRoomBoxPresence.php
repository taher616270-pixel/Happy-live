<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\NullPorts;

use Modules\VoiceRooms\Contracts\RoomBoxPresence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** No lucky box feature on this server: no room has a box. */
final class NullRoomBoxPresence implements RoomBoxPresence
{
    public function eager(string $shape = self::ALL): array
    {
        return [];
    }

    public function flagQuery(Builder|Model $rooms, ?int $viewerId): Builder
    {
        return $rooms instanceof Model ? $rooms->newQuery() : $rooms;
    }

    public function hasOpenBox(Model $room): bool
    {
        return false;
    }

    public function roomsWithBoxFor(array $roomIds, ?int $viewerId): array
    {
        return [];
    }

    public function boxes(int $roomId, ?int $viewerId): iterable
    {
        return collect();
    }

    public function boxesPayload(int $roomId, ?int $viewerId): mixed
    {
        return [];
    }
}
