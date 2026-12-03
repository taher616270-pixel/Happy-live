<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

use Modules\VoiceRooms\Support\Rooms\RoomsForChat;

/** a base without the voice rooms feature: nobody is in a room. */
final class NullRoomsForChat implements RoomsForChat
{
    public function headerRoom(?int $nowRoomUid): array
    {
        return [
            'has_password' => false,
            'room' => ['id' => 0, 'name' => '', 'image' => '', 'mode' => 0, 'room_background' => '', 'exp' => null, 'is_live' => false, 'stream_type' => 'audio'],
        ];
    }
}
