<?php

namespace Modules\VoiceRooms\Database\Seeders;

use Modules\VoiceRooms\Entities\Room;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoomMaxAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {

        $rooms = Room::get();
        foreach ($rooms as $room) {
            $room->max_admin = 0;
            $room->save();
        }
    }
}
