<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Http\Resources\Api\V1\UserResource;
use App\Rules\ImageSizeRule;
use App\Support\LocalizedText;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Domain\Services\RoomCreator;
use Modules\VoiceRooms\Domain\Services\RoomModeSwitcher;
use Modules\VoiceRooms\Domain\Services\RoomReads;
use Modules\VoiceRooms\Domain\Services\RoomSettingsWriter;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Concerns\RoomFailureMessage;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Modules\VoiceRooms\Traits\Rooms\ChangeRoomMode;
use Throwable;

/**
 * Creating a room and changing what it is: the create call, the password, the image, the mode and the mic mode.
 */
class RoomLifecycleController extends Controller
{
    use RoomFailureMessage;
    use ChangeRoomMode;

    protected $creator;
    protected $modes;
    protected $reads;
    protected $settings;

    public function __construct(
        RoomCreator $creator,
        RoomModeSwitcher $modes,
        RoomReads $reads,
        RoomSettingsWriter $settings,
    ) {
        $this->creator = $creator;
        $this->modes = $modes;
        $this->reads = $reads;
        $this->settings = $settings;
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request)
    {

        $validator = Validator::make($request->all(), [
            // Owner decision (#322, 2026-09-29): the paid custom-background-
            // upload feature is removed, so the room image is no longer
            // optional at creation. The app already enforces this
            // client-side (form_add_info_body.dart), this is the backend
            // half of the same contract.
            'room_cover' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', new ImageSizeRule(),],

        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }

        // an animated cover (a gif, an animated webp...) is the VIP privilege 22, read from the file's bytes like the profile picture
        if (\Modules\Profile\Support\AnimatedPicture::refusedFile($request->user(), $request->file('room_cover'))) {
            return Common::apiResponse(false, __('voicerooms::api_responses.animated_cover'), null, 422);
        }

        $request['show']  = true;
        $request['numid'] = \Modules\VoiceRooms\Helpers\RoomHelper::generateUniqueNumid();
        $user = $request->user();

        try {
            $roomType = $request->type ?? 'audio';

            // Strict: in PHP 8 `true == 'audio'`, and create(string $type) then
            // stored a dead room of type "1" - uncharged, and unlimited (#91).
            if ($roomType !== 'audio') {
                return Common::apiResponse(false, 'Room type not matched', null, 400);
            }

            $room = $this->reads->findRoomUserByType($user->id, $roomType);
            if ($room) {
                return Common::apiResponse(true, "You already have a room of type {$roomType}", new RoomResource($room), 200);
            }

            $room = $this->creator->create($request, $user, $roomType);

            return Common::apiResponse(true, 'created', new RoomResource($room), 200);
        } catch (Exception $exception) {
            $message = $this->roomFailureMessage($exception, 'RoomController: create room failed');
            return Common::apiResponse(false, $message, null, 400);
        }
    }

    public function check_room(Request $request)
    {

        $request['show'] = true;
        $id = $request->room_id;
        $room = $this->reads->findRoom($id);
        if (!$room) {
            return Common::apiResponse(0, 'Room not found', null, 404);
        }

        $data = [
            'is_live' => $room->is_live ? true : false,
            'is_locked' => empty($room->room_pass) ? false : true,

        ];
        return Common::apiResponse(true, '', $data, 200);
    }

    //add ban
    public function removeRoomPass(Request $request)
    {
        try {
            $room = $this->settings->changePasswordRoom($request->owner_id, $request->room_id, $request->user()->id);
        } catch (\Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException $e) {
            // Fixed, translated message only - never $e->getMessage(). Anything
            // that is NOT this specific exception (e.g. a DB failure) is left
            // to propagate uncaught, exactly as before this method had any
            // try/catch at all: a generic 500 that hides its details, not a
            // "no permission" answer with the query text in it.
            return Common::apiResponse(0, __('you don not have permission'), null, 422);
        }
        if (!$room) return Common::apiResponse(0, 'room not found', null, 422);

        $data = [
            "messageContent" => [
                "message" => "changeBackground",
                "imgbackground" => $room->final_room_image ??  '',
                "roomDescription" => $room->room_description ?? "",
                "roomImg" => $room->room_cover ?? "",
                // "room_type" => @$room->myType->name ?? "",
                "room_type" => LocalizedText::of($room->roomCategory, 'name'),
                "room_name" => @$room->room_name ?? "",
                "is_locked" => false

            ]
        ];
        $json = json_encode($data);
        RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
        return Common::apiResponse(1, 'success');
    }

    public function changeRoomImage(Request $request)
    {
        $ownerId = $request->owner_id;

        try {
            $room = $this->settings->changeRoomImage($ownerId, $request->user()->id);
        } catch (\Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException $e) {
            // Fixed, translated message only - never $e->getMessage().
            return Common::apiResponse(0, __('you don not have permission'), null, 422);
        } catch (Throwable $e) {
            Log::error('changeRoomImage failed', [
                'owner_id' => $ownerId,
                'user_id'  => $request->user()->id,
                'error'    => $e->getMessage(),
            ]);
            return Common::apiResponse(0, 'Something went wrong', null, 500);
        }

        $json = $this->changeBackground($room, $request->owner_id, \Modules\VoiceRooms\Entities\Room::PK_IMAGE);

        RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);

        \App\Events\Users\UserActivity::dispatchAfterCommit((int) $request->user()->id, 'images', 'row');

        return Common::apiResponse(true, __('success process'));
    }

    public function changeMode(Request $request)
    {
        $currentMode = $request->mode;
        if ($currentMode === null || (!$request->owner_id && !$request->room_id)) return Common::apiResponse(0, 'missing param', null, 422);
        return $this->modes->changeMode($request, $currentMode);
    }

    public function changeMicMode(Request $request)
    {
        $currentMode = $request->mode;
        if ($currentMode === null || !$request->owner_id) return Common::apiResponse(0, 'missing param', null, 422);
        return $this->modes->changeModeMic($request, $currentMode);
    }

    public function firstOfRoom(Request $request)
    {
        $OwnerId = $request->owner_id;
        if (!$OwnerId) return Common::apiResponse(0, 'missing param', null, 422);
        $firstRoomOwner = $this->reads->getFirstRoomOwner($OwnerId);
        return Common::apiResponse(1, '', ['user' => new UserResource($firstRoomOwner->sender), 'total' => (int)$firstRoomOwner->total], 200);
    }
}
