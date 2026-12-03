<?php

namespace Modules\VoiceRooms\Facades;

use App\Models\User;
use Illuminate\Support\Facades\Facade;


/**
 * @method static checkUserIsAdminOrOwner(string $room_admin, int $owner_id)
 */
class RoomHelper extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'RoomHelper';
    }


}
