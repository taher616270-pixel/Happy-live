<?php

namespace Modules\VoiceRooms\Database\Seeders;

use Modules\VoiceRooms\Entities\RoomCategory;
use Illuminate\Database\Seeder;

/**
 * White-label baseline: ship at least one usable room class + room type so a
 * fresh client install is NEVER empty — the user can create a room out of the
 * box without the client first having to add a type from the control panel.
 *
 * Every update of the server runs it: it writes only while there is no category at all, so a category the client renamed or deleted
 * does not come back.
 */
class DefaultRoomCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (RoomCategory::query()->exists()) {
            return;
        }

        // Parent "class" (parent_id = null) — room types are its children.
        $class = RoomCategory::create(
            ['name_en' => 'General', 'parent_id' => null, 'name' => 'عام', 'name_ar' => 'عام', 'img' => '', 'enable' => 1, 'sort' => 1]
        );

        // Default room "type" (a child of the class) — what the user picks when
        // creating a room. Clients can rename/add more from the panel.
        RoomCategory::create(
            ['name_en' => 'Party', 'parent_id' => $class->id, 'name' => 'بارتي', 'name_ar' => 'بارتي', 'img' => '', 'enable' => 1, 'sort' => 1]
        );
    }
}
