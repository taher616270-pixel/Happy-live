<?php

namespace Modules\VoiceRooms\Services;

use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Services\RoomLevels;


class UpgradeRoomLevelServices
{
    public function sendGift(Room &$room, $diamonds)
    {
        $this->addDiamond($room, (int)$diamonds);
    }

    public function  addDiamond(Room &$room, $diamonds)
    {
        $room->total_diamond += $diamonds;
        $room->save();
        $this->checkUserLevelUpgrated($room);
    }


    public function checkUserLevelUpgrated(Room &$room)
    {
        $user = $room->owner;
        $oldroomLevel = $room->level;

        $roomLevel = RoomLevels::forTotal($room->total_diamond);
        if ($roomLevel && $roomLevel->level > $oldroomLevel) {
            $room->level_id = $roomLevel->id;
            $room->level =  $roomLevel->level;
            $room->save();
            // $room->exp =  $roomLevel->exp;
            // said as a text event ('rooms.level_up': room id, owner id, level): whoever pays level rewards listens
            event('rooms.level_up', [(int) $room->id, (int) $user->id, (int) $roomLevel->level]);
        }
    }
}
