<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\NullPorts;

use Modules\VoiceRooms\Contracts\StreamPkBattles;

/** No live PK add-on on this server: no room is in a battle, nothing is scored. */
final class NullStreamPkBattles implements StreamPkBattles
{
    public function resolveForGift(int $roomId): array
    {
        return [false, null];
    }

    public function shouldSpeculativelyRecover(int $roomId): bool
    {
        return false;
    }

    public function activeBattleId(int $roomId): ?int
    {
        return null;
    }

    public function activeBattleById(int $battleId): ?int
    {
        return null;
    }

    public function dispatchScore(int $roomId, int $points, string $uid, ?string $senderId, ?string $senderName, ?string $senderAvatar, ?int $battleId, int $sentAt, array $receiverIds): void
    {
    }
}
