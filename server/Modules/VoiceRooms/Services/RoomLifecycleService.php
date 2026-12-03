<?php

namespace Modules\VoiceRooms\Services;

use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;
use App\Models\User;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::ifRoomHasband/banDuration/remaining/kickOfAllUsersRoom are now
 * one-line delegators to this class.
 *
 * Calls back into \Modules\VoiceRooms\Services\RoomHands::quitHand2() and RoomData::sendToStream() (both
 * trait methods mixed into Common via RoomTrait/RoomDataTrait, out of this
 * stage's scope) rather than duplicating them.
 */
class RoomLifecycleService
{
    public static function ifRoomHasband($owner_id, $roomType)
    {
        $room = Room::where('uid', $owner_id)->where('type', $roomType)->first();

        if ($room) {
            $ban = $room->bans()
                ->whereRaw("created_at + INTERVAL duration HOUR > ?", [now()])
                ->first();
            return $ban ? true : false;
        }
        return false;
    }


    public static function banDuration($owner_id, $roomType)
    {
        $room = Room::where('uid', $owner_id)->where('type', $roomType)->first();
        $deuration = 0;
        $remaining = 0;

        if ($room) {
            $ban = $room->bans()
                ->whereRaw("created_at + INTERVAL duration HOUR > ?", [now()])
                ->first();

            $deuration = $ban->duration;
            $remaining = self::remaining($ban);
        }

        return [$deuration, $remaining];
    }

    public static function remaining($ban)
    {
        // Get raw UTC datetime
        $createdAt = \Carbon\Carbon::parse($ban->getAttributes()['created_at'], 'UTC');

        $banExpiration = $createdAt->addHours($ban->duration);

        $now = now();

        // Get total remaining minutes
        $diffInMinutes = $now->diffInMinutes($banExpiration, false);

        if ($diffInMinutes <= 0) {
            return __('voicerooms::api.ban_expired');
        }

        $hours = floor($diffInMinutes / 60);
        $minutes = $diffInMinutes % 60;

        if ($hours >= 1) {
            return "{$hours}h:{$minutes}m";
        } else {
            return "{$minutes}" . ' ' . __('minute');
        }
    }

    public static function kickOfAllUsersRoom(\Modules\VoiceRooms\Entities\Room $room)
    {
        $usersIdInRooms = RoomVisitor::query()->where(['room_id' => $room->id])->pluck('user_id')->toArray();
        User::whereIn('id', $usersIdInRooms)->update(['now_room_uid' => 0]);
        RoomVisitor::query()->where(['room_id' => $room->id])->delete();

        //reset carisma
        if ($room->charizma_status) self::handleCharismaStatusOnLogout($room, $usersIdInRooms, $room->uid);

        //leave mic

        //        foreach ($usersIdInRooms as $userId) {
        //            if (isset($room->microphone)) {
        //
        //                $microphones = explode(',', $room->microphone);
        //                if (in_array($userId, $microphones)) {
        //                    MicDayTimer::calcTime($userId);
        //                }
        //            }
        //            self::quit_hand_2($room->uid, $userId);
        //        }

        $micUserIds = $room->microphones()->pluck('user_id')->filter()->all();

        foreach ($usersIdInRooms as $userId) {
            if (in_array($userId, $micUserIds, true)) {
                MicDayTimer::calcTime($userId);
            }

            \Modules\VoiceRooms\Services\RoomHands::quitHand2($room->uid, $userId);
        }

        $room->update(['is_live' => false]);
        if ($room->room_admin == null) {
            $room->update(['is_afk' => 0]);
        }
        app(\Modules\VoiceRooms\Contracts\RoomPks::class)->endRunning((int) $room->id);
    }

    private static function handleCharismaStatusOnLogout($room, $users, $ownerId)
    {
        // Charisma is fully client-side (owner decision): no backend storage to
        // clear. Emit only a reset cue so every client zeroes the seat charisma
        // when the whole room is kicked.
        $ms = [
            'messageContent' => [
                "message" => "closeCharisma",
            ]
        ];

        RoomData::sendToStream('SendCustomCommand', $room->id, $ownerId, json_encode($ms));
    }
}
