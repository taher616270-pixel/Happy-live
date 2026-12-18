<?php

declare(strict_types=1);

namespace App\Support\NullPorts;

use App\Contracts\GiftRooms;
use App\Support\Gifts\GiftRoom;

/**
 * No feature on this server owns a place a gift goes to: no room exists, so the sender refuses a room gift with "room does not exist"
 * before a coin moves. It computes nothing and writes nothing.
 */
final class NullGiftRooms implements GiftRooms
{
    public function find(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return null;
    }

    public function findWithMics(?int $ownerUid, ?int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return null;
    }

    public function findForHistory(int $roomId, string $kind = self::KIND_ROOM): ?GiftRoom
    {
        return null;
    }

    public function addSession(GiftRoom $room, int|float $amount): void
    {
    }

    public function incrementSession(int $roomId, int|float $amount, string $kind = self::KIND_ROOM): void
    {
    }

    public function refreshLifetime(GiftRoom $room): void
    {
    }

    public function giftSettled(GiftRoom $room, int $senderId, int|float $total): void
    {
    }

    public function creditTopUser(int $roomId, int $userId, int|float $coins, string $kind = self::KIND_ROOM): void
    {
    }

    public function levelUp(int $roomId, int|float $total, string $kind = self::KIND_ROOM): void
    {
    }

    public function names(iterable $roomIds, string $kind = self::KIND_ROOM): array
    {
        return [];
    }

    public function resolveId(int $number, string $kind = self::KIND_ROOM): ?int
    {
        return null;
    }

    public function publish(int $roomId, int $senderId, array $frames, string $kind = self::KIND_ROOM): void
    {
    }
}
