<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

use Modules\VoiceRooms\Support\Rooms\RoomStage;

/** a base without the voice rooms feature: no room exists, so a feature that lives in a room finds none. */
final class NullRoomStage implements RoomStage
{
    public function findRoom(?string $uid, int|string|null $id): ?object
    {
        return null;
    }

    public function bannerCard(int $roomId): array
    {
        return [];
    }

    public function roomCards(array $roomIds): array
    {
        return [];
    }

    public function roomIdsOwnedIn(array $countryIds): \Illuminate\Contracts\Database\Query\Builder|array
    {
        return [];
    }

    public function modelClass(): ?string
    {
        return null;
    }

    public function sendFrame(int $roomId, int $userId, string $frame): void {}
}
