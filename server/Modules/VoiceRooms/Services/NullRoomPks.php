<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Contracts\RoomPks;

/** no room-PK add-on: no PK anywhere, nothing to mirror or close */
final class NullRoomPks implements RoomPks
{
    public function runningStatus(int $roomId): int
    {
        return 0;
    }

    public function runningStatuses(array $roomIds): array
    {
        return [];
    }

    public function enterPayload(int $roomId): array
    {
        return ['pk' => new \stdClass(), 'is_pk' => 0];
    }

    public function syncMics(int $roomId, mixed $mics): void {}

    public function dispatchScore(int $userId, int $roomId, array $receivedIds, float $totalPrice, object $room, string $idempotencyKey): void {}

    public function endRunning(int $roomId): void {}
}
