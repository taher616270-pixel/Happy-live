<?php

namespace Modules\VoiceRooms\Domain\Services;

use Modules\VoiceRooms\Exceptions\RoomUserHandling\PermissionNotAllow;
use Modules\VoiceRooms\Facades\RoomHelper;
use Modules\VoiceRooms\Entities\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Modules\RoomBoom\Entities\TotalRoomGift;

class RoomStateService
{
    /**
     * @throws PermissionNotAllow
     * @throws \Exception
     */
    public function muteUserStatus(int $userId, Room $room, bool $isMute = true)
    {
        $admins   = $room->room_admin ?? '';
        $owner_id = $room->uid;

        if (!RoomHelper::checkUserIsAdminOrOwner($admins, $owner_id)) {
            throw new PermissionNotAllow(__('voicerooms::api_responses.you_dont_have_permission'));
        }

        $mutedUsersArr = ($room->muted_users != '') ? explode(',', $room->muted_users) : [];

        if ($isMute) {
            if (in_array($userId, $mutedUsersArr)) throw new \Exception(__('voicerooms::api_responses.user_already_muted'));
            $mutedUsersArr[] = $userId;
        } else {
            if (!in_array($userId, $mutedUsersArr)) throw new \Exception(__('voicerooms::api_responses.user_already_un_muted'));
            $mutedUsersArr = array_diff($mutedUsersArr, [$userId]);
        }
        $room->muted_users = implode(',', $mutedUsersArr);
        $room->save();

    }

    public function getRoomBackground(?Room $room)
    {
        if ($room == null) return '';
        return @$room->final_room_image ?? '';

    }

    /**
     * Today's total_room_gifts row of the room, created by exactly one caller and returned LOCKED (FOR UPDATE).
     *
     * UNIQUE (room_id, day) is what stops two workers from both creating it (six simultaneous gifts made six rows, six
     * ladders and a boom that exploded more than once). The lock is held until the caller's transaction ends, so the
     * gifts of one room are counted one after the other: the total each one reads is the total the one before it wrote.
     * Outside a transaction the lock is released at once and the caller does an atomic increment.
     *
     * Nothing is READ before the lock is won: a plain SELECT opens the transaction's snapshot, and a caller that then waits
     * for the lock would read the rows of the gift before it (booms, contributors) as they were before it committed. The row
     * is made with INSERT .. ON DUPLICATE KEY UPDATE, which takes the EXCLUSIVE lock whether the row is new or not: the
     * workers queue on it instead of each taking a shared lock (INSERT IGNORE, or a locking read of a missing row) and
     * deadlocking when they ask to raise it, which the caller's own transaction would not retry.
     */
    public function getOrCreateTotalRoomGift($roomId, $todayStart)
    {
        $day = Carbon::parse($todayStart)->toDateString();
        $now = Carbon::now();

        TotalRoomGift::query()->upsert(
            [['room_id' => $roomId, 'day' => $day, 'current_total' => 0, 'created_at' => $now, 'updated_at' => $now]],
            ['room_id', 'day'],
            ['room_id']
        );

        return TotalRoomGift::where('room_id', $roomId)->where('day', $day)->lockForUpdate()->firstOrFail();
    }
}
