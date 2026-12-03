<?php

namespace Modules\VoiceRooms\Traits\Rooms;

use Modules\VoiceRooms\Entities\Room;
use Illuminate\Http\Request;

trait ChangeRoomMode
{
    /**
     * @param Room $room
     * @param int $owner_id
     * @param string $image
     * @return false|string
     */
    public function changeBackground(Room $room, int $owner_id, string $image = ''): string|false
    {
        $room->loadMissing('myType');
        $data = [
            "messageContent" => [
                "message"       => "changeBackground",
                "imgbackground" => $image ?: "",
                "roomDescription"     => $room->room_description ?: "",
                "roomImg"       => $room->room_cover ?: "",
                "room_type"     => @$room->myType->name ?: "",
                "room_name"     => @$room->room_name ?: ""
            ]
        ];
        $json = json_encode($data);
        return $json;
    }
}
