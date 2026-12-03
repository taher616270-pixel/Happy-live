<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Support\Rooms\RoomsForChat;
use Modules\VoiceRooms\Entities\Room;

/**
 * The voice rooms' answer to the chat's port (RoomsForChat): the room card of the chat header.
 */
final class EloquentRoomsForChat implements RoomsForChat
{
    public function headerRoom(?int $nowRoomUid): array
    {
        $room = $nowRoomUid ? Room::where('id', $nowRoomUid)->first() : null;
        if ($room !== null && \App\Support\UserPayload::value(null, 'hide_room', $room->owner, false)) {
            $room = null;
        }

        return [
            'has_password' => (bool) ($room && $room->room_pass),
            'room' => [
                'id' => $room->id ?? 0,
                'name' => $room->room_name ?? '',
                'image' => $room->room_cover ?? '',
                'mode' => $room->mode ?? 0,
                'room_background' => $room->final_room_image ?? '',
                'exp' => $room?->session_string,
                'is_live' => $room->is_live ?: false,
                'stream_type' => $room->type ?? 'audio',
            ],
        ];
    }
}
