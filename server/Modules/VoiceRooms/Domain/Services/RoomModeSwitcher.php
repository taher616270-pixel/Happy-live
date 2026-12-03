<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Helpers\Common;
use GuzzleHttp\Promise\Utils;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Traits\Rooms\ChangeRoomMode;

/**
 * Switching a room's mode and its mic mode, and the seats and background that come with it.
 */
class RoomModeSwitcher
{
    use ChangeRoomMode;

    public function __construct(
        private readonly RoomRepository $repository,
        private readonly RoomReads $reads,
    ) {}

    public function changeMode($request, $currentMode)
    {
        $user = request()->user();
        $roomId = $request->room_id;
        $room = $roomId
            ? $this->repository->findById($roomId)
            : $this->repository->findRoomUserEnableAudio($request->owner_id);

        if (!$room) return Common::apiResponse(0, 'not found', null, 404);
        if ($user->id != $room->uid) return Common::apiResponse(0, __('you don not have permission'), null, 404);
        if (\Modules\VoiceRooms\Services\RoomModeService::isBlocked($currentMode)) {
            return Common::apiResponse(0, __('this feature stopped'), null, 404);
        }
        $lastMode = $room->mode;
        $room->mode = $currentMode;
        $room->save();
        $this->resetRoomMicrophones($room);
        $jsons = [];
        $mode = \Modules\VoiceRooms\Services\RoomModeService::name($currentMode);
        $ms   = [
            'messageContent' => ['message' => 'roomMode', 'mode' => $mode]
        ];
        $json = json_encode($ms);
        $jsons[] = $json;

        $jsons[] = $this->changeBackground($room, $room->uid, (new RoomStateService())->getRoomBackground($room));

        $promises = \Modules\VoiceRooms\Services\RoomStreamPush::sendToStream3('SendCustomCommand', $room->id, $request->user()->id, $jsons);
        try {
            Utils::unwrap($promises);
        } catch (\Throwable $e) {
            // \Log::error("changeMode: stream send failed - " . $e->getMessage());
        }

        return Common::apiResponse(1, 'done', null, 201);
    }

    public function changeModeMic($request, $currentMode)
    {
        $room =  $this->reads->findRoomUser($request->owner_id);
        if (!$room) return Common::apiResponse(0, 'not found', null, 404);
        // owner_id is whatever the caller typed, so the room it resolves is
        // anyone's. Owner only, same as changeMode and rooms/{id}/edit - the app
        // never calls this route, so no room-admin flow depends on it.
        if ($request->user()->id != $room->uid) {
            return Common::apiResponse(0, __('you don not have permission'), null, 404);
        }
        // Fourth writer of rooms.mode, and the only one that had no gate: the
        // other three refuse a switched-off mode, this one wrote it through.
        if (\Modules\VoiceRooms\Services\RoomModeService::isBlocked($currentMode)) {
            return Common::apiResponse(0, __('this feature stopped'), null, 404);
        }
        //get last mode of rooms to if is cinema mode and change it update room background
        $lastMode = $room->mode;
        $room->mode = $currentMode;
        $room->save();
        $jsons = [];
        $map = [];
        $mode = $currentMode;
        $ms   = [
            'messageContent' => array_merge($map, ['message' => 'roomMode', 'mode' => $mode])
        ];
        $json = json_encode($ms);
        $jsons[] = $json;

        $promises = \Modules\VoiceRooms\Services\RoomStreamPush::sendToStream3('SendCustomCommand', $room->id, $request->user()->id, $jsons);

        try {
            Utils::unwrap($promises);
        } catch (\Throwable $e) {
        }
        return Common::apiResponse(1, 'done', null, 201);
    }

    public function changeModeCreateRoom($request, $currentMode, Room $room)
    {
        // Same youtube_status gate as changeMode: this create-room path used to
        // skip it, letting the app enter Cinema (mode 5) while the admin switch
        // was off. Throwing lands in the create() caller's catch → clean 400.
        if (\Modules\VoiceRooms\Services\RoomModeService::isBlocked($currentMode)) {
            throw new \Exception(__('this feature stopped'));
        }

        $lastMode = $room->mode;

        $room->mode = $currentMode;
        $jsons = [];
        $mode = \Modules\VoiceRooms\Services\RoomModeService::name($currentMode);
        $ms = [
            'messageContent' => ['message' => 'roomMode', 'mode' => $mode]
        ];
        $json = json_encode($ms);
        $jsons[] = $json;
        if ($lastMode == '3' && $currentMode != '3') {
            $jsons[] = $this->changeBackground($room, $room->uid, $this->getRoomBackground($room));
        }
        \Modules\VoiceRooms\Services\RoomStreamPush::sendToStream3('SendCustomCommand', $room->id, $request->user()->id, $jsons);
    }

    public function resetRoomMicrophones($room)
    {
        RoomMicrophone::where('room_id', $room->id)->delete();
        $mic = RoomMicrophone::create([
            'room_id'  => $room->id,
            'user_id'  => $room->uid,
            'position' => 0,
            'status'   => 1,
        ]);
    }

    public function getRoomBackground(?Room $room)
    {
        if ($room == null) return '';
        return $room->final_room_image ?? '';
    }
}
