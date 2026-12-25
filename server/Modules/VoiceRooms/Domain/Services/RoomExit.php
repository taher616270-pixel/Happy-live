<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Models\User;
use App\Support\SchemaProbe;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Services\MicDayTimer;

/**
 * A user leaving a room.
 */
class RoomExit
{
    public function __construct(
        private readonly RoomRepository $repository,
    ) {}

    public function quiteRoom2($ownerId, User $user, $roomId = null)
    {
        $room = $roomId
            ? $this->repository->findById($roomId)
            : $this->repository->findRoomUserEnableAudio($ownerId);
        if (!$room)  throw new \Exception(__("Room not found for this owner."));
        // Charisma is client-side seat state now: no backend reset on quit.

        //        if (isset($room->microphone)) {
        //
        //            $microphones = explode(',', $room->microphone);
        //            if (in_array($user->id, $microphones)) {
        //                MicDayTimer::calcTime($user->id);
        //            }
        //        }

        $micUserIds = $room->microphones()->pluck('user_id')->filter()->all();
        if (in_array($user->id, $micUserIds, true)) {
            MicDayTimer::calcTime($user->id);
        }

        $res = \Modules\VoiceRooms\Services\RoomHands::quitHand2($ownerId, $user->id);
        $visitorIdsList = explode(',', $res);

        $user->now_room_uid = 0;
        $user->save();
        \Modules\VoiceRooms\Support\RoomDoor::left((int) $room->id, (int) $user->id);

        // leaving the room also leaves the live team PK he is in (nothing without the live team PK add-on)
        \App\Support\FeatureCalls::call('live_team_pk.leave_room', null, $room);

        if ($room->uid == $user->id && SchemaProbe::hasColumn('rooms', 'is_live') && $room->type !== 'audio') {
            $room->update(['is_live' => false]);
        }

        if ($room->is_afk == null && $room->room_admin == null) {
            $room->is_afk = 0;
        }

        if ($user->id == $ownerId && $room->room_admin == null) {
            $room->is_afk = 0;
        }
        $this->repository->updateRoomUser($room);

        return [$visitorIdsList, $room->id];
    }
}
