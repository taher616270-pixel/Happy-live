<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\Rooms;

/**
 * PORT RoomsForChat: what the chat asks of the voice rooms feature: the room a user is in, shown at the top of his
 * conversation. It is a room matter: the chat asks, the voice rooms answer and shape the room. Ids and plain arrays cross this line, never a Room model. Without the voice rooms the
 * base binds {@see NullRoomsForChat}: nobody is in a room, and no banner is accepted (so nothing is charged for one).
 */
interface RoomsForChat
{
    /**
     * The room a user is in now, as another user's chat header shows it: the room users.now_room_uid names (that column holds
     * rooms.id on this path), or the empty shape when there is none, it does not exist, or its owner hides it.
     *
     * @return array{has_password: bool, room: array{id: int, name: string, image: string, mode: int, room_background: string, exp: ?string, is_live: bool, stream_type: string}}
     */
    public function headerRoom(?int $nowRoomUid): array;
}
