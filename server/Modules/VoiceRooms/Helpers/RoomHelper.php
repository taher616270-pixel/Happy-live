<?php

namespace Modules\VoiceRooms\Helpers;

use Illuminate\Support\Facades\Auth;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomAdministrator;

class RoomHelper
{
    /**
     * Single source for room numid generation (API store, admin panels,
     * dashboard). Draws a 7-digit number and verifies it is free; the stream
     * webhook (onRoomStarted) resolves owners by numid, so a duplicate numid
     * attributes a broadcast to the wrong owner. The rooms.numid unique index
     * is the final arbiter for the check-then-insert race; callers inserting
     * concurrently get a 1062 and may simply retry the request.
     */
    public static function generateUniqueNumid(): string
    {
        for ($i = 0; $i < 25; $i++) {
            $numid = (string) random_int(1000000, 9999999);
            if (!Room::where('numid', $numid)->exists()) {
                return $numid;
            }
        }

        // 9M-value space exhausted at this density is implausible; widen once.
        do {
            $numid = (string) random_int(10000000, 99999999);
        } while (Room::where('numid', $numid)->exists());

        return $numid;
    }

    public static function checkUserIsAdminOrOwner(string $admins, $ownerId): bool
    {
        $userId = Auth::id();
        $admins = explode (',',$admins);
        return ($userId == $ownerId || in_array ($userId, $admins) );
    }

    /**
     * Per-power authorization for a room moderation action.
     *
     * The room OWNER can do anything. A room admin can do a given $power only
     * when their granted permission set contains it; a NULL permission set means
     * "all powers" (legacy admins, and admins promoted with the "all" toggle).
     * As a back-compat fallback, an admin listed only in the legacy CSV
     * (rooms.room_admin) — with no row in room_administrators yet — keeps full
     * powers, so this can be enforced additively without breaking older rooms.
     *
     * @param int|null $roomId
     * @param string   $power  one of the 9 granular powers
     *                          (kick_from_room, ban_users, mute_users,
     *                          remove_from_mic, lock_seats, music,
     *                          manage_requests, manage_chat, invite_to_mic)
     */
    public static function can(?int $roomId, string $power): bool
    {
        $userId = Auth::id();
        if (!$roomId || !$userId) return false;

        $room = Room::find($roomId);
        if (!$room) return false;

        // Owner is omnipotent.
        if ($userId == $room->uid) return true;

        $admin = RoomAdministrator::where('room_id', $roomId)
            ->where('user_id', $userId)
            ->first();

        if ($admin) {
            $perms = $admin->permissions; // array | null (null = all powers)
            if ($perms === null) return true;
            return in_array($power, $perms, true);
        }

        // Legacy CSV admin (not yet migrated to room_administrators) = full powers.
        $legacy = explode(',', $room->room_admin ?? '');
        return in_array((string) $userId, $legacy, true);
    }

}
