<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

/**
 * The engine role a user may join a room with, from the room row and never from the request (#137).
 */
final class StreamRoleResolver
{
    private const ROLE_RANK = ['visitor' => 0, 'audience' => 0, 'guest' => 1, 'admin' => 2, 'host' => 3];

    /**
     * The engine role this user may join the room with: host for rooms.uid,
     * admin for a room administrator (room_administrators row or the legacy
     * rooms.room_admin CSV), audience for anyone else. A requested role lower
     * than that is honoured (an owner may join as audience); a higher one is
     * capped. An app that sends no role gets its entitlement.
     */
    public function grantedRole(?\Modules\VoiceRooms\Entities\Room $room, int $userId, ?string $requested): string
    {
        $entitled = 'audience';

        if ($room && (int) $room->uid === $userId) {
            $entitled = 'host';
        } elseif ($room && (
            \Modules\VoiceRooms\Entities\RoomAdministrator::where('room_id', $room->id)->where('user_id', $userId)->exists()
            || in_array((string) $userId, explode(',', (string) $room->room_admin), true)
        )) {
            $entitled = 'admin';
        }

        if ($requested === null || !isset(self::ROLE_RANK[$requested])) {
            return $entitled;
        }

        return self::ROLE_RANK[$requested] < self::ROLE_RANK[$entitled] ? $requested : $entitled;
    }
}
