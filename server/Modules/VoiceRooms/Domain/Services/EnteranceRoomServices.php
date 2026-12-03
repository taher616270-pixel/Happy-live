<?php

namespace Modules\VoiceRooms\Domain\Services;

use App\Helpers\Common;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use Modules\Profile\Social\Jobs\SendNotificationToAllFollowers;
use Modules\VoiceRooms\Entities\EnteredRoom;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Entities\RoomVisitor;
use App\Models\User;
use Modules\VoiceRooms\Domain\Repositories\EnteranceRoomRepository;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use App\Domain\Repositories\UserRepository;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\SchemaProbe;

class EnteranceRoomServices
{
    protected $roomRepository;
    protected $userRepository;
    protected $enteranceRoomRepository;

    public function __construct(RoomRepository $roomRepository, UserRepository $userRepository)
    {
        $this->roomRepository = $roomRepository;
        $this->userRepository = $userRepository;
    }

    public function enteranceRoom($modelClass)
    {
        if (!class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            throw new \InvalidArgumentException('Invalid model class');
        }

        $modelInstance = new $modelClass;
        $enternaceRepo = new EnteranceRoomRepository($modelInstance);
        return $enternaceRepo;
    }


    //////////////////////////////////////////////////////room visitors//////////////////////////////////////////
    ///////////////////////////////


    public function enterRoom($user, $request, $room_pass, Room $room)
    {
        $owner_id = $room->uid;
        if ($request->sub_type == 'random') {
            $owner_id = $this->roomRepository->randomOwner();
        }

        // if owner id not path throw error
        if (!$owner_id) return Common::apiResponse(0, 'not found', null, 404);

        if (!$room) return Common::apiResponse(false, 'No room yet, please create first', null, 404);
        // if(($room->count_room_socket == 0 ) && $room->uid != $user_id && $room->pin != 1 )return Common::apiResponse(false, __('voicerooms::api_responses.closedRoom'), null, 402);
        if ($room->room_status == 2) {
            return Common::apiResponse(0, __('room_closed'));
        }
        // Room ban / timed kick (TYPE 2 + TYPE 3) via the authoritative repo — same
        // gate as the live path. Replaces the old room_black string parse which
        // leaked permanent bans ($arr[2] undefined) and scrubbed them on entry.
        if ($banResponse = $this->checkRoomBanOrKick($room, $user)) {
            return $banResponse;
        }


        if ($room->room_pass &&  $owner_id != $user->id) {
            if (!$room_pass)  return Common::apiResponse(false, __('The room is locked, please enter the password'), null, 409);
            if ($room->room_pass != $room_pass) return Common::apiResponse(false, __('Password is incorrect, please re-enter'), null, 410);
        }

        $this->deleteOldRoomMic($user, $room);

        if ($user->id == $owner_id) {
            $room->is_afk = 1;
            // Mirror of exit-room: owner re-entering a non-audio room resumes the
            // broadcast, otherwise is_live stays false forever after the first exit
            // and the room never shows in /rooms/live-rooms again.
            if (SchemaProbe::hasColumn('rooms', 'is_live') && $room->type !== 'audio') {
                $room->is_live = true;
            }
            $room->save();
            if ($room->count_room_socket == 0) {

                    dispatch(new SendNotificationToAllFollowers($room->uid))->onQueue('notification_heavy');

            }
        }


        $room_info = (new EnterRoomCollection($room, $user->id));

        $room_info = $room_info->toArray($request);


        $this->updateRoom($user->id, $owner_id, $room);
        $this->enterTheRoomCreateOrUpdate($user->id, $owner_id, $room->id);
        // $this->updateRoomVisitor($user_id, $owner_id, $room);

        //send to stream
        $user->enableSaving = false;
        $user->now_room_uid = (int)$room->id;
        $user->save();

        if (config('app.env') != "production") {
            try {
                RoomVisitor::firstOrCreate([
                    'user_id' => $user->id,
                    'room_id' => $room->id,
                ]);
            } catch (\Exception $e) {
                Log::error('Failed to create room visitor', ['user_id' => $user->id, 'room_id' => $room->id, 'error' => $e->getMessage()]);
                // Continue even if visitor creation fails
            }
        }

        return Common::apiResponse(true, '', $room_info);
    }

    public function deleteOldRoomMic($user, $room)
    {
        RoomMicrophone::where('user_id', $user->id)->where('room_id', '!=', $room->id)->delete();
        // the partner's picture is cosmetic: the push goes through the queue, never the entry critical path
        event('voice_rooms.room.left', [$user, true]);
    }



    private function updateRoom($user_id, $owner_id, Room &$room)
    {
        // $this->updateRoomVisitors($user_id, $owner_id, $room);

        if ($room->charizma_status && ($room->charizma_timestamp  + 86400) < now()->timestamp) {
            $room->charizma_timestamp = null;
            $room->charizma_status = false;
            // Charisma is client-side now: cue clients to hide/zero the seat
            // charisma (no backend storage to clear).
            RoomData::sendToStream('SendCustomCommand', $room->id, $room->uid, json_encode([
                'messageContent' => ['message' => 'closeCharisma'],
            ]));
        }
        if ($room->uid == $user_id) {
            $room->is_live = true;
        }

        $room->save();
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
        // DISTINCT COUNT + lockForUpdate on the shared per-room TotalRoomGift row
        // serializes concurrent entries to the same room; the response never uses
        // the result. Recompute on the queue; afterCommit guarantees the
        // EnteredRoom upsert above is visible to the job.
        dispatch(function () use ($room_id) {
            \App\Support\FeatureCalls::call('room_boom.room_visited', null, (int) $room_id);
        })->onQueue('default')->afterCommit();
    }


    public function makeRequestInviteRoom($user, $request)
    {
        $room = Room::where('uid', '=', $request->owner_id)->first();
        if (!$room) throw new Exception('room not found');

        $sent = \App\Support\FeatureCalls::call('chat.send_room_invite', 0, (int) $user->id, (int) $request->user_id, (int) $request->owner_id, (int) $room->id);
        if ($sent === 0) {
            return Common::apiResponse(0, __('chat_not_available'), [], 404);
        }

        $user2 = User::find($request->user_id);
        if ($user2->is_logout != 1) {
            $tokens_notfacion = [\DB::table('users')->where('id', $user2->id)->value('notification_id')];
            $body = json_encode([
                'title' => __('I invite you to enter my room'),
                'room_owner_id' => intval($request->owner_id),
                'room_id' => intval($room->id),
                'status' => 0
            ]);
            Common::send_firebase_notification($tokens_notfacion, $user->name, $body, messageType: 'text');
        }

        return Common::apiResponse(1, __('entrance_room_sent_successfully'));
    }




    private function getOwnerId(Request $request, Room $room): ?int
    {
        return $request->type === 'random'
            ? $this->roomRepository->randomOwner()
            : $room->uid;
    }

    private function validateRoomStatus(Room $room, $user)
    {
        if (!$room) {
            return Common::apiResponse(false, 'No room yet, please create first', null, 404);
        }

        if ($room->room_status == 2) {
            return Common::apiResponse(0, __('room_closed'));
        }

        if ($banResponse = $this->checkRoomBanOrKick($room, $user)) {
            return $banResponse;
        }

        return null;
    }

    /**
     * Authoritative room-ban / timed-kick gate (TYPE 2 + TYPE 3), used by BOTH the
     * audio and live entry paths. Reads the room_id-scoped, expiry- & permanent-aware
     * RoomBlacklist table (NOT the fragile legacy room_black string, which leaked
     * permanent bans and was never read on the live path). The room owner is never
     * banned from their own room. Returns the blocking response or null to allow.
     */
    private function checkRoomBanOrKick(Room $room, $user)
    {
        // The engine refuses a banned identity too, but its ban can be missing (its call failed): the room's own list is the one that always has the row.
        // An audio room only: a live stream's ban is the live feature's (its kit flow).
        if ($room->type !== 'audio') {
            return null;
        }

        if ((int) $user->id === (int) $room->uid) {
            return null;
        }

        $banRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);
        if (!$banRepo->isBlacklisted($room->id, $user->id)) {
            return null;
        }

        $remaining = $banRepo->getTimeRemaining($room->id, $user->id); // seconds; null = permanent
        if ($remaining) {
            $minutes = max(1, (int) ceil($remaining / 60));
            // remaining_time (seconds) lets the app render a live countdown timer
            // with NO further server calls; kick_type tells it which copy to show.
            return Common::apiResponse(
                false,
                __('voicerooms::api.kickedTemporarily', ['minutes' => $minutes]),
                ['remaining_time' => $remaining, 'kick_type' => 'kick', 'code' => 'user_banned'],
                403
            );
        }

        return Common::apiResponse(
            false,
            __('voicerooms::api.youAreBannedFromRoom'),
            ['kick_type' => 'ban', 'code' => 'user_banned'],
            403
        );
    }

    private function checkRoomPassword(Room $room, ?string $roomPass, int $ownerId, int $userId)
    {
        if ($room->room_pass && $ownerId !== $userId) {
            if (!$roomPass) {
                return Common::apiResponse(false, __('The room is locked, please enter the password'), null, 409);
            }
            if ($room->room_pass !== $roomPass) {
                return Common::apiResponse(false, __('Password is incorrect, please re-enter'), null, 410);
            }
        }
        return null;
    }

    private function handleOwnerLogic(Room $room, $user): void
    {
        if ($user->id === $room->uid) {
            $room->is_afk = 1;
            // Mirror of exit-room: owner re-entering a non-audio room resumes the
            // broadcast (see liveRooms() filter on is_live + is_afk).
            if (SchemaProbe::hasColumn('rooms', 'is_live') && $room->type !== 'audio') {
                $room->is_live = true;
            }
            $room->save();

            if ($room->count_room_socket == 0) {
                try {
                    dispatch(new SendNotificationToAllFollowers($room->uid))->onQueue('notification_heavy');
                } catch (\Throwable $e) {
                    Log::warning('Failed to dispatch follower notification: ' . $e->getMessage());
                }
            }
        }
    }

    private function prepareRoomInfo(Room $room, $user, Request $request): array
    {
        $roomInfo = (new EnterRoomCollection($room, $user->id))->toArray($request);
        return $roomInfo;
    }

    private function finalizeRoomEnter($user, int $ownerId, Room $room): void
    {
        $this->updateRoom($user->id, $ownerId, $room);
        $this->enterTheRoomCreateOrUpdate($user->id, $ownerId, $room->id);

        $user->enableSaving = false;
        $user->now_room_uid = $ownerId;
        $user->save();

        if (config('app.env') !== "production") {
            RoomVisitor::firstOrCreate([
                'user_id' => $user->id,
                'room_id' => $room->id,
            ]);
        }
    }
}
