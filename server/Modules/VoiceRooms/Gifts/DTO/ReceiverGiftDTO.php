<?php

namespace Modules\VoiceRooms\Gifts\DTO;

use Modules\VoiceRooms\Gifts\Support\GiftRoom;

class ReceiverGiftDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public string $avatar,
        public int $vipLevel,
        public int $senderLevel,
        public int $receiverLevel,
    ) {}

    public static function fromUser($user): self
    {
        return new self(
            id: (int) ($user->id ?? 0),
            name: (string) ($user->name ?? ''),
            avatar: (string) (\App\Support\Avatar::of($user) ?? ''),
            vipLevel: (int) ($user->userVip->level ?? 0),
            senderLevel: (int) ($user->total_sender_level ?? 0),
            receiverLevel: (int) ($user->total_received_level ?? 0),
        );
    }
    public static function fromRoom(GiftRoom $room): self
    {
        return new self(
            id: $room->id,
            name: $room->name,
            avatar: $room->cover,
            vipLevel: 0,
            senderLevel: 0,
            receiverLevel: 0,
        );
    }
}
