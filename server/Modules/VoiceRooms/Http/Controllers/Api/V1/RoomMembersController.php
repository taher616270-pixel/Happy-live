<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Domain\Services\RoomExit;
use Modules\VoiceRooms\Domain\Services\RoomReads;
use Modules\VoiceRooms\Entities\KickRecord;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomMicrophone;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Concerns\RoomFailureMessage;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomVisitorsResource;

/**
 * Who is in the room: its visitors, leaving it and removing someone from it.
 */
class RoomMembersController extends Controller
{
    use RoomFailureMessage;

    protected $exit;
    protected $reads;

    public function __construct(
        RoomExit $exit,
        RoomReads $reads,
    ) {
        $this->exit = $exit;
        $this->reads = $reads;
    }

    public function getRoomUsers(Request $request)
    {
        $uid  = $request->owner_id;
        try {
            [$allData, $roomAdminActive] = $this->reads->roomUsers($request);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: roomUsers failed');
            return Common::apiResponse(false, $message, null, 407);
        }

        [$senderLevels, $receivedImage] = \App\Support\FeatureCalls::call('levels.list_badges', [collect(), collect()], $allData);
        RoomVisitorsResource::initializeData($senderLevels, $receivedImage, $roomAdminActive, $uid);
        $data = RoomVisitorsResource::collection($allData);

        return Common::apiResponse(1, '', $data);
    }

    //------------------------------------------------------------------ops----------------------------------------------------------------
    //get_room_by_owner_id
    public function quit_room_2(Request $request)
    {
        if (!$request->owner_id && !$request->room_id) {

            return Common::apiResponse(false, __('missing parameter'), null, 422);
        }
        try {
            $user = $request->user();
            // Charisma is client-side seat state now: no backend reset/broadcast on quit.
            [$visitorIdsList, $roomId] = $this->exit->quiteRoom2($request->owner_id, $user, $request->room_id);
            $this->handleLeaveCp($user, $roomId);
            $room = Room::find($roomId);
            if ($user->id === $room->uid) {
                $room->is_afk = 0;
                $room->save();
            }
            $this->updateMicrophone2($room->uid, $user->id);
            $this->deleteOldRoomMic($user, $room);
            return Common::apiResponse(true, 'exited', ['visitor_ids_list' => $visitorIdsList]);
        } catch (Exception $exception) {
            $message = $this->roomFailureMessage($exception, 'RoomController: quit_room_2 failed');
            return Common::apiResponse(0, $message, null, 400);
        }
    }

    //exit the room
    //getRoomUsers
    // mic sequence list
    // on the mic
    //leave mic
    //mute mic place
    //unmute mic place
    //lock mic place
    //open mic place
    //Turn off user microphone
    //Open user voice microphone
    //kick out of the room
    public function out_room(Request $request)
    {
        $uid      = $request->owner_id ?: 0;
        $roomId = $request->room_id;
        $black_id = (int) ($request->user_id ?: 0);
        $duration = \Modules\VoiceRooms\Domain\Services\RoomExpulsion::kickMinutes($request->minutes);
        // Two distinct moderation actions share this endpoint:
        //   - 'kick' (طرد): a TIMED removal ($duration minutes). The room stays
        //     visible in the target's home; they can re-enter when it expires.
        //   - 'ban'  (حظر): a PERMANENT ban. The room is hidden from the target's
        //     home and they cannot re-enter until an admin/owner unbans them.
        // A kick is at most 24 hours (a bigger number is cut to it); only type=ban is permanent.
        $type = $request->type === 'ban' ? 'ban' : 'kick';

        if ((!$uid && !$roomId) || !$black_id) return Common::apiResponse(0, 'invalid data', null, 422);
        if (!User::whereKey($black_id)->exists()) return Common::apiResponse(0, 'invalid data', null, 422);
        // #735: a kick is refused for kick protection (9); a permanent ban for ban protection (15) as well as 9
        if ($type === 'ban' ? \Modules\VoiceRooms\Support\VipRoomPrivileges::banProtected($black_id) : \Modules\VoiceRooms\Support\VipRoomPrivileges::kickProtected($black_id)) return Common::apiResponse(0, 'cant kick this user', null, 422);
        //        if (!Common::can_kick ($black_id)) return Common::apiResponse (0,'cant kick this user',null,403);
        $room = $roomId
            ? Room::find($roomId)
            : Room::where('uid', $uid)->where('type', 'audio')->first();
        if (!$room) return Common::apiResponse(0, 'room not found', null, 422);
        $uid = $room->uid;
        $room_id = @$room->id;

        // Authorization: owner can always act; an admin needs the matching granular
        // power (ban_users for a permanent ban, kick_from_room for a timed kick).
        // can() falls back to full powers for legacy CSV admins, so older rooms are
        // unaffected — only granular-restricted admins are now actually enforced.
        $requiredPower = $type === 'ban' ? 'ban_users' : 'kick_from_room';
        if (!\Modules\VoiceRooms\Helpers\RoomHelper::can((int) $room->id, $requiredPower)) {
            return Common::apiResponse(0, 'You do not have permission to perform this action', null, 403);
        }

        // The owner can never be kicked/banned from their own room.
        if ($black_id == $room->uid) {
            return Common::apiResponse(0, 'cant kick this user', null, 422);
        }

        // Use new RoomBlacklistRepository with dual-write
        $blacklistRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);

        // The read of what stands and the write of the new row are one step under the room's row lock: two moderators (a ban and a kick) in the same moment
        // cannot leave the weaker one on top.
        [$result, $banInEngine] = \Illuminate\Support\Facades\DB::transaction(function () use ($blacklistRepo, $room, $black_id, $type, $duration) {
            \Modules\VoiceRooms\Entities\Room::whereKey($room->id)->lockForUpdate()->first();
            $banInEngine = true;

            if ($type === 'ban') {
                // Permanent ban (no expiry) — strongest action, always overrides any
                // existing timed kick.
                $blacklistRepo->removeBan($room->id, $black_id);
                $result = $blacklistRepo->addBan($room->id, $black_id, Auth::id(), null, 'Permanently banned');
            } else {
                $durationSeconds = $duration * 60; // Convert minutes to seconds
                // A timed kick must NEVER shorten an existing stronger ban: if the target
                // is already permanently banned or under a longer timed kick, keep it.
                if ($blacklistRepo->isBlacklisted($room->id, $black_id)) {
                    $isPermanent = $blacklistRepo->isPermanentBan($room->id, $black_id);
                    $remaining   = (int) $blacklistRepo->getTimeRemaining($room->id, $black_id);
                    if (!$isPermanent && $durationSeconds > $remaining) {
                        $blacklistRepo->removeBan($room->id, $black_id);
                        $result = $blacklistRepo->addBan($room->id, $black_id, Auth::id(), $durationSeconds, 'Kicked out for ' . $duration . ' minutes');
                    } else {
                        $result = true; // existing stronger ban preserved
                        $banInEngine = false; // and the engine keeps the longer one too
                    }
                } else {
                    $result = $blacklistRepo->addBan($room->id, $black_id, Auth::id(), $durationSeconds, 'Kicked out for ' . $duration . ' minutes');
                }
            }

            return [$result, $banInEngine];
        });

        if ($result) {
            // Out at once; a kick keeps him out for $duration minutes (the minutes go to the engine with the order), a ban until it is lifted.
            app(\Modules\VoiceRooms\Domain\Services\RoomExpulsion::class)->expel($room, $black_id, $type === 'ban' ? null : $duration * 60, $banInEngine);
            $b = User::find($black_id);
            $n    = $b ? ($b->name ?: 'nan') : 'nan';

            // record kicked user
            $user_request = $request->user();
            KickRecord::create([
                "kicked_user_id" => $user_request->id,
                "user_id" => $black_id,
                "room_id" => $room_id,
            ]);

            // In the moderator's language (X-localization), like every API text;
            // it was pinned to 'ar' for every room (#121).
            $message = $type === 'ban'
                ? __('voicerooms::api.permanentBanRoom', ['name' => $b->name ?? 'nan', 'actionName' => $request->user()->name])
                : __('voicerooms::api.blockRoom', ['name' => $b->name ?? 'nan', 'actionName' => $request->user()->name, 'duration' => $duration]);

            RoomData::sendToStream_2('SendBroadcastMessage', $room_id, $uid, 'room', $message);
            return Common::apiResponse(1, 'success');
        } else {
            return Common::apiResponse(0, 'fail', null, 400);
        }
    }

    public function calcTime($uid)
    {
        \Modules\VoiceRooms\Services\MicDayTimer::calcTime((int) $uid);
    }

    public function deleteOldRoomMic($user, $room)
    {
        RoomMicrophone::where('user_id', $user->id)->delete();
        event('voice_rooms.room.left', [$user, false]);
    }

    public function handleLeaveCp($user, $roomId)
    {
        event('voice_rooms.mic.left', [$user, (int) $roomId]);
    }

    private function updateMicrophone2($room_uid, $user_id)
    {
        $user = User::query()->find($user_id);
        if (!$user) return;
        // Charisma is client-side seat state now; this only performs the mic-hand
        // bookkeeping (the prior ExtraDataInRoom cleanup is gone).
        \Modules\VoiceRooms\Services\RoomHands::goMicrophoneHand2($room_uid, $user_id);
    }
}
