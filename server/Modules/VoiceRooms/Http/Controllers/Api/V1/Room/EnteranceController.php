<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1\Room;

use App\Helpers\WebPHelper;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Traits\Rooms\ChangeRoomMode;
use App\Models\User;

use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Entities\LiveTime;
use Illuminate\Support\Facades\Auth;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\RoomCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Modules\VoiceRooms\Http\Requests\EditRoomRequest;

use Modules\VoiceRooms\Repositories\RoomRepoInterface;
use App\Http\Resources\Api\V1\MiniUserResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomUserResource;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Modules\VoiceRooms\Domain\Services\EnterRoomService;
use Modules\VoiceRooms\Domain\Services\EnteranceRoomServices;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Crypt;

class EnteranceController extends Controller
{
    use ChangeRoomMode;


    protected $repo;
    protected $enteranceRoomService;

    public function __construct(RoomRepoInterface $repo, EnteranceRoomServices $enteranceRoomService)
    {
        $this->repo = $repo;
        $this->enteranceRoomService = $enteranceRoomService;
    }

    public function updateRoomCount(Request $request)
    {
        if (!$request->header('X-Pusher-Key') === config('services.pusher.app_key')) {
            abort(403, 'Invalid Pusher webhook request');
        }
        $name = $request->events[0]['name'];
        $user_id = $request->events[0]['user_id'];

        if ($name !== 'member_added') {
            // RemoveUserFromRoomJob::dispatch( $user_id);
            $user = User::find($user_id);
            if ($user) {
                $room = Room::where('uid', $user->now_room_uid)->first();
                if ($room) {

                    $user->now_room_uid = 0;
                    $user->update();

                    $room->count_room_socket -= 1;
                    $room->update();
                }
            }
        }
        return response()->json(['status' => 'Webhook received']);
    }

    public function usersRoom(Request $request)
    {
        //        $user_id  = Auth::id();
        $usersIds = (array)$request->users_ids;
        $users = \App\Support\UserExtensions::applyScope(User::withoutProfileAppends()->with([
            'profile',
            'UserVip',
        ]), 'roomCardPacks')   // the store's part by name: the bubble packs and the worn bubble
            // the store dropped roomCardPacks: every card then read its packs and their wares one query at a time;
            // the packs with their wares in one read each for the whole list, asked by name (nothing registered = the plain list)
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_items'))
            ->whereIn('id', $usersIds)->get();

        [$senderLevels, $receivedImage] = \App\Support\FeatureCalls::call('levels.list_badges', [collect(), collect()], $users);
        RoomUserResource::initializeData($senderLevels, $receivedImage);
        $data = RoomUserResource::collection($users);
        return Common::apiResponse(1, '', $data);
    }

    public function usersRoomVisitor(Request $request)
    {
        //        $user_id  = Auth::id();
        $ownerId = @$request->owner_id;
        if (!$ownerId) return Common::apiResponse(false, __('room not found'));
        $room = Room::withoutProfileAppends()->where('uid', $ownerId)->first();
        if (!$room) return Common::apiResponse(false, __('room not found'));

        // Use repository to get visitor IDs (avoid N+1 query issue)
        $visitorRepo = app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class);
        $usersIds = $visitorRepo->getVisitorIds($room->id)->toArray();

        $users = \App\Support\UserExtensions::applyScope(User::withoutProfileAppends()->with([
            'profile',
            'UserVip',
        ]), 'roomCardPacks')   // the store's part by name: the bubble packs and the worn bubble
            // the store dropped roomCardPacks: every card then read its packs and their wares one query at a time;
            // the packs with their wares in one read each for the whole list, asked by name (nothing registered = the plain list)
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_items'))
            ->whereIn('id', $usersIds)->get();

        [$senderLevels, $receivedImage] = \App\Support\FeatureCalls::call('levels.list_badges', [collect(), collect()], $users);
        RoomUserResource::initializeData($senderLevels, $receivedImage);
        $data = RoomUserResource::collection($users);
        return Common::apiResponse(1, '', $data);
    }


    /**
     * @throws \Exception
     */
    public function enter_room(Request $request, EnterRoomService $enterRoomServices): JsonResponse
    {
        $user     = $request->user();
        $roomId   = (int)$request->input('room_id');
        $roomPass = $request->input('room_pass');

        if (!$roomId) {
            return $this->errorResponse(__('Please provide a room id.'), 422);
        }

        $room = $this->findRoom($roomId);
        if (!$room) {
            return $this->errorResponse(__('Room not found.'), 404);
        }
        $guard = app(\App\Services\BanGuard::class);
        if ($ban = \Modules\VoiceRooms\Support\RoomBans::entryRestriction($guard, $user, $room)) {
            return $guard->restrictionRefusal($ban);
        }

        $room->load('microphones.user.profile');

        if ($banResponse = $enterRoomServices->checkRoomBan($user, $room)) {
            return $banResponse;
        }

        $type  =  $room->type;
        $audioRoom = Common::getSettingValue('audio_room') ?? 1;
        if ($type == 'audio'  && !$audioRoom) return Common::apiResponse(false, 'Audio rooms are disabled', null, 400);

        // A live broadcast is OVER the moment its host closes it — a stale
        // card/list entry must not let viewers in. The owner is exempt:
        // re-entering resumes the broadcast (handleOwnerLogic flips is_live
        // back on).
        if ($type !== 'audio' && $room->uid != $user->id && !$room->is_live) {
            return $this->errorResponse(__('This live stream has ended'), 423);
        }

        $this->setDefaultBackground();

        $response = $this->handleRoomType($type, $user, $request, $roomPass, $room);
        if ($response->getStatusCode() === 200) {
            \App\Events\Users\UserActivity::dispatchAfterCommit((int) $user->id, 'enter_room', null, 1, (string) $roomId);
        }

        return $response;
    }


    private function errorResponse(string $message, int $code, array $extra = []): JsonResponse
    {
        return Common::apiResponse(0, $message, $extra ?: null, $code);
    }

    private function findRoom(int $roomId): ?Room
    {
        return Room::with([
            'roomLevel',
            'owner.profile',
            'owner.UserVip.OVip',
            'owner.country',
            ...\App\Support\KnownRelations::of(Room::class, ['taskStream', 'taskStreamRoom']),
            'roomCategory',
            ...\App\Support\KnownRelations::of(Room::class, ['family']),
            ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::imageAll(),
            'roomVisitors',
            ...\App\Support\FeatureCalls::call('room_game.eager', []),
            // Seats render in EnterRoomCollection::getMicrophones2(): it reads each
            // seat's user + profile.avatar. Without eager-loading these were lazy
            // per seat (1 + N + N queries on every room entry) — a tail-latency
            // source on this hot path. Eager-load eliminates the N+1.
            'microphones.user.profile',
        ])->find($roomId);
    }

    private function isRoomBanned(int $ownerId, string $roomType): bool
    {
        return \Modules\VoiceRooms\Services\RoomLifecycleService::ifRoomHasband($ownerId, $roomType);
    }

    private function setDefaultBackground(): void
    {
        \Modules\VoiceRooms\Support\DefaultRoomBackground::apply();
    }

    private function handleRoomType(?string $type, $user, Request $request, $roomPass, Room $room): JsonResponse
    {
        return match ($type) {
            'audio' => $this->enteranceRoomService->enterRoom($user, $request, $roomPass, $room),
            default => $this->errorResponse(__('Invalid room type. Allowed types: audio.'), 422),
        };
    }

    private function updateRoom($user_id, $owner_id, Room &$room)
    {
        $this->updateRoomVisitors($user_id, $owner_id, $room);

        if ($room->charizma_status && ($room->charizma_timestamp + 86400) < now()->timestamp) {
            $room->charizma_timestamp = null;
            $room->charizma_status = false;
            // Charisma is client-side now: just cue clients to hide/zero the seat
            // charisma (no backend storage to clear).
            RoomData::sendToStream('SendCustomCommand', $room->id, 0, json_encode([
                'messageContent' => ['message' => 'closeCharisma'],
            ]));
        }

        $room->save();
    }

    //exit the room
    public function quit_room(Request $request)
    {

        if (!$request->owner_id) Common::apiResponse(false, __('voicerooms::api_responses.missing_owner_id'), null, 422);
        $user_id = $request->user()->id;
        $room = Room::query()->where('uid', $request->owner_id)->first();
        if ($room) {
            $room->count_room_socket -= 1;
            if ($room->count_room_socket < 0) {
                $room->count_room_socket = 0;
            }
            $room->enableSaving = false;
            $room->save();
        }
        // Charisma is client-side seat state now: the leaving user's seat charisma
        // resets on the client — no backend reset/broadcast on room quit.
        $res = \Modules\VoiceRooms\Services\RoomHands::quitHand($request->owner_id, $user_id);
        $visitor_ids_list = explode(',', $res);
        $user = $request->user();
        $user->now_room_uid = 0;
        $user->save();
        $this->calcTime($user_id);

        $this->handleLeaveCp($user, $room);

        return Common::apiResponse(true, 'exited', ['visitor_ids_list' => $visitor_ids_list]);
    }

    public function handleLeaveCp($user, $room)
    {
        event('voice_rooms.mic.left', [$user, $room->id]);
    }




    public function out_room(Request $request)
    {
        $uid = $request->owner_id ?: 0;
        $black_id = (int) ($request->user_id ?: 0);
        $duration = $request->minutes ?: 5;
        if (!$uid || !$black_id) return Common::apiResponse(0, 'invalid data', null, 422);
        if (\Modules\VoiceRooms\Support\VipRoomPrivileges::kickProtected($black_id)) return Common::apiResponse(0, 'cant kick this user', null, 403);

        $room = Room::where('uid', $uid)->first();
        if (!$room) return Common::apiResponse(0, 'room not found', null, 422);

        $room_id = $room->id;

        // Use new RoomBlacklistRepository with dual-write
        $blacklistRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);
        $durationSeconds = $duration * 60; // Convert minutes to seconds

        // Check if already banned and update, or add new ban
        if ($blacklistRepo->isBlacklisted($room_id, $black_id)) {
            // Remove old ban
            $blacklistRepo->removeBan($room_id, $black_id);
        }

        // Add new ban with updated duration
        $result = $blacklistRepo->addBan(
            $room_id,
            $black_id,
            Auth::id(), // banned_by
            $durationSeconds,
            'Kicked out for ' . $duration . ' minutes'
        );

        if ($result) {
            //exit the room
            \Modules\VoiceRooms\Services\RoomHands::quitHand($uid, $black_id);
            $user = User::find($black_id);
            if ($user) {
                $user->now_room_uid = 0;
                $user->save();
            }
            $mc = [
                'messageContent' => [
                    'message' => 'kickout',
                    'duration' => $duration
                ]
            ];
            $json = json_encode($mc);
            $b = User::find($black_id);
            $n = 'nan';
            if ($b) {
                $n = $b->name ?: 'nan';
            }
            RoomData::sendToStream_4('SendCustomCommand', $room_id, $uid, $black_id, $json);
            $this->calcTime($black_id);
            RoomData::sendToStream_2('SendBroadcastMessage', $room_id, $uid, 'room', __('voicerooms::api.blockRoom', [
                'name' => $n, 'actionName' => Auth::user()->name ?? '', 'duration' => $duration,
            ]));
            return Common::apiResponse(1, 'success');
        } else {
            return Common::apiResponse(0, 'fail', null, 400);
        }
    }

    private function enterTheRoomCreateOrUpdate($user_id, $owner_id, $room_id)
    {
        EnteredRoom::query()->updateOrCreate(
            [
                'uid' => $user_id,
                'ruid' => $owner_id,
                'rid' => $room_id
            ],
            [
                'entered_at' => now()
            ]
        );
    }

    public function calcTime($uid)
    {
        \Modules\VoiceRooms\Services\MicDayTimer::calcTime((int) $uid);
    }


    public function update(EditRoomRequest $request, $id)
    {
        try {
            $user = $request->user();
            $type = $request->get('type', 'audio');

            $room = $this->repo->findByType($id, $type);
            if (!$room) {
                return Common::apiResponse(false, 'Room not found', null, 404);
            }
            if ($user->id != $room->uid) return Common::apiResponse(0, __('you don not have permission'), null, 404);

            if ($request->room_name) {
                $room->room_name = $request->room_name;
            }

            if ($request->hasFile('room_cover')) {
                if (\Modules\Profile\Support\AnimatedPicture::refusedFile($user, $request->file('room_cover'))) {
                    return Common::apiResponse(false, __('voicerooms::api_responses.animated_cover'), null, 422);
                }

                //  $room->room_cover = Common::upload('rooms', $request->file('room_cover'));

                $validation = Common::validateMedia($request->file('room_cover'), 'room');
                if (!$validation['valid']) {
                    return Common::apiResponse(false, $validation['error'], null, 404);
                }

                $room->room_cover = \App\Services\Media\MediaFileService::uploadOptimized(
                    'rooms',
                    $request->file('room_cover'),
                    'room',
                    Room::class,
                    $room->id,
                    'room_cover'
                );
            }

            if ($request->free_mic) {
                $room->free_mic = $request->free_mic;
            }

            if ($request->room_description) {
                $room->room_description = $request->room_description;
            }

            if ($type) {
                $room->type = $type;
                $room->is_live = false;
            }

            if ($request->room_pass) {
                $room->room_pass = $request->room_pass;
            }

            if (!is_null($request->mode)) {
                $this->changeMode($request, $request->mode, $room);
            }

            if ($request->room_type) {
                if (!RoomCategory::query()->where('id', $request->room_type)->where('enable', 1)->exists()) return Common::apiResponse(0, 'type not found', null, 404);
                $room->room_type = $request->room_type;
            }

            if ($request->room_class) {
                if (!RoomCategory::query()->where('id', $request->room_class)->where('enable', 1)->exists()) return Common::apiResponse(0, 'class not found', null, 404);
                $room->room_class = $request->room_class;   // Was a copy-paste writing room_type
            }
            $background_me = '';

            if ($request->room_background) {
                /*if (!Background::query ()->where ('id',$request->room_background)->where ('enable',1)->exists ()){
                    return Common::apiResponse (0,'background not found',null,404);
                }*/
                if ($request->change == 'app') {
                    $room->room_background = $request->room_background;

                    app(\Modules\VoiceRooms\Contracts\RoomBackgroundSource::class)->applyToRoom((int) $room->id, null);
                }
                if ($request->change == 'me') {
                    // The room-backgrounds add-on decides what is selectable (the owner's own, still valid, not taken off by an
                    // administrator); without it nothing is, and the answer is 404
                    $background_me = app(\Modules\VoiceRooms\Contracts\RoomBackgroundSource::class)->applyToRoom((int) $room->id, (int) $request->room_background);
                    if ($background_me === null) {
                        return Common::apiResponse(false, 'background not found', null, 404);
                    }
                    $room->room_background = null;
                }
            }
            //    $this->repo->save ($room);

            $room->save();
            $room = Room::with(['myType', ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::imageAll()])->find($room->id);

            $request['owner_id'] = $room->uid;
            $is_locked = false;
            if ($room->room_pass != null) {
                $is_locked = true;
            }
            $data = [
                "messageContent" => [
                    "message" => "changeBackground",
                    "imgbackground" => $background_me ? @$background_me : $room->final_room_image,
                    "roomDescription" => $room->room_description ?: "",
                    "roomImg" => $room->room_cover ?: "",
                    "room_type" => @$room->myType->name ?: "",
                    "room_name" => @$room->room_name ?: "",
                    "is_locked" => @$is_locked ?: false,
                    "type_room" => @$room->type_room ?: "",
                    "is_live" => @$room->is_live ?: false,
                ]
            ];
            $json = json_encode($data);
            RoomData::sendToStream('SendCustomCommand', $room->id, $request->user()->id, $json);
            $request->is_update = true;
            // return 0;
            $room_info = (new EnterRoomCollection($room, $request->user()->id));
            $room_info = $room_info->toArray($request);

            return Common::apiResponse(true, '', $room_info);
        } catch (\Exception $exception) {
            // The raw exception message was being returned in the
            // `data` field, which is still part of the JSON response the
            // client receives.
            \Log::error('EnteranceController: enter room handling failed', [
                'error' => $exception->getMessage(),
            ]);
            return Common::apiResponse(false, 'failed', null, 400);
        }
    }

    public function changeMode($request, $currentMode, Room $room)
    {
        // Same youtube_status gate as the change_room_mode path: this edit-room
        // path used to skip it, letting the app flip a room into Cinema (mode 5)
        // while the admin switch was off. Thrown → caught by update()'s catch → 400.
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

    public function getRoomBackground(?Room $room)
    {
        if ($room == null) return '';
        return $room->final_room_image;
    }

    public function updateRoomVisitors($user_id, $owner_id, Room &$room): void
    {
        //        $room->count_room_socket += 1;
        //        $visitors                = explode(',', $room->room_visitor);
        //        if ($visitors[0] == '') $visitors = [];
        //        if (!in_array($user_id, $visitors)) {
        //            $visitors[]         = $user_id;
        //            $visitors           = array_unique($visitors);
        //            $visitors           = trim(implode(",", $visitors), ",");
        //            $room->room_visitor = $visitors;
        //        }

    }

    public function invite_user(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'owner_id' => 'required|exists:rooms,uid',
        ]);

        if ($validator->fails()) {
            $errors = implode(',', $validator->errors()->all());
            return Common::apiResponse(0, $errors);
        }
        $user = $request->user();
        try {
            $send = $this->enteranceRoomService->makeRequestInviteRoom($user, $request);
            return $send;
        } catch (\Exception $th) {
            // \Log::error('Error inviting to room: ' . $th->getMessage());
            return Common::apiResponse(0,     $th->getMessage(), [], 500);
        }
    }
}
