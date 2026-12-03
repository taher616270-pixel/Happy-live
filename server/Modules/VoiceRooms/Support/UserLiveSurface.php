<?php

namespace Modules\VoiceRooms\Support;

use App\Models\User;
use App\Support\UserExtensions;

/** Whether a user row is broadcasting now: User.php used to define it itself; same name, same body. */
final class UserLiveSurface
{
    public static function register(): void
    {
        UserExtensions::method('is_in_live', function (User $u) {
            // Check if user has any active room with visitors
            return $u->rooms()->where('room_status', 1)->whereHas('roomVisitors')->exists();
        }, 'voice_rooms');
    }
}
