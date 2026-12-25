<?php

namespace Modules\VoiceRooms\Charisma\Http;

use Modules\VoiceRooms\Entities\Room;
use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Helpers\RoomHelper;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class CharismaStatusController extends Controller
{
    /**
     * Toggle the room's charisma visibility flag. Charisma is now
     * SERVER-AUTHORITATIVE: the backend owns the per-room cumulative totals in
     * Redis (RoomCharismaStore). This endpoint flips the rooms column, clears
     * the per-room charisma store (a toggle — on OR off — starts a fresh round),
     * and broadcasts the start/close cue so clients re-render from a clean slate.
     */
    public function changeStatus(Request $request): JsonResponse
    {
        $roomId = $request->room_id;
        $room = Room::find($roomId);

        if (!$room) {
            return Common::apiResponse(0, __('voicerooms::api.charisma_room_not_found'), null, 404);
        }

        // Owner or any room admin, the same gate as mute and the blacklist.
        // Checked before the flip: a refused toggle must not reset
        // the room's running totals or cue its viewers.
        if (!RoomHelper::checkUserIsAdminOrOwner($room->room_admin ?? '', $room->uid)) {
            return Common::apiResponse(0, __('voicerooms::api.charisma_you_dont_have_permission'), null, 403);
        }

        $room->charizma_status = !$room->charizma_status;
        $isFalse = $room->charizma_status == 0;
        $room->charizma_timestamp = $isFalse ? null : now()->timestamp;
        $room->save();

        // Reset the per-room charisma store on every toggle: turning OFF clears
        // stale totals; turning ON starts the new round at zero.
        \Modules\VoiceRooms\Charisma\RoomCharismaStore::reset((int) $room->id);

        $ms = [
            'messageContent' => [
                "message" => $room->charizma_status ? 'startCharisma' : 'closeCharisma',
            ]
        ];
        $json = json_encode($ms);
        RoomData::sendToStream('SendCustomCommand', $roomId, Auth::id(), $json);

        return Common::apiResponse(
            1,
            'charisma status is changed',
            [
                "room_id" => $room->id,
                "charisma_status" => $room->charizma_status
            ],
            200
        );
    }
}
