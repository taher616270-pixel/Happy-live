<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Support\Agora\AgoraRtcToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Agora voice layer's server side, in the base (the VoiceRooms module is
 * signed and untouched): mint the room's RTC token and read its seat state.
 *
 * The channel is the room id, the Agora uid is the user id. Publishing is
 * granted only to the room owner or to a user the seats table says is on a
 * microphone (the app takes the seat through rooms/up-microphone first, then
 * asks for a publisher token); everyone else joins as audience. The App
 * Certificate comes from the environment and never leaves the server.
 */
class AgoraRoomController extends Controller
{
    public function token(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        if ($roomId <= 0) {
            return Common::apiResponse(false, 'room_id is required', null, 422);
        }

        $appId = (string) config('agora.app_id', '');
        $certificate = (string) config('agora.app_certificate', '');
        if ($appId === '' || $certificate === '') {
            return Common::apiResponse(false, 'Agora is not configured on this server', ['code' => 'agora_not_configured'], 503);
        }

        // rooms.uid is the room's public number, not its owner; the owner
        // is owner_id (what enter_room answers). Comparing uid to the user
        // id never matched, so the owner only published via a seat row.
        $columns = ['id'];
        if (Schema::hasColumn('rooms', 'owner_id')) {
            $columns[] = 'owner_id';
        }
        $room = DB::table('rooms')->where('id', $roomId)->first($columns);
        if (!$room) {
            return Common::apiResponse(false, 'room does not exist', null, 404);
        }

        $user = $request->user();
        $publisher = (isset($room->owner_id) && (int) $room->owner_id === (int) $user->id) || $this->isOnMicrophone($roomId, (int) $user->id);
        $ttl = (int) config('agora.token_ttl', 3600);
        $token = AgoraRtcToken::build($appId, $certificate, (string) $roomId, (int) $user->id, $publisher, $ttl);
        if ($token === '') {
            return Common::apiResponse(false, 'Agora keys are invalid', ['code' => 'agora_keys_invalid'], 503);
        }

        return Common::apiResponse(true, '', [
            'app_id' => $appId,
            'token' => $token,
            'channel' => (string) $roomId,
            'uid' => (int) $user->id,
            'role' => $publisher ? 'publisher' : 'audience',
            'expires_in' => $ttl,
        ]);
    }

    /** The room's seats as the microphones table holds them, with each holder's face. */
    public function state(Request $request)
    {
        $roomId = (int) $request->input('room_id');
        if ($roomId <= 0) {
            return Common::apiResponse(false, 'room_id is required', null, 422);
        }
        if (!Schema::hasTable('room_microphones')) {
            return Common::apiResponse(true, '', ['seats' => []]);
        }

        $seats = DB::table('room_microphones')
            ->leftJoin('users', 'users.id', '=', 'room_microphones.user_id')
            ->where('room_microphones.room_id', $roomId)
            ->orderBy('room_microphones.position')
            ->get([
                'room_microphones.position',
                'room_microphones.user_id',
                'room_microphones.status',
                'users.name as user_name',
                Schema::hasColumn('users', 'image') ? 'users.image as user_image' : DB::raw('NULL as user_image'),
            ])
            ->map(fn ($row) => [
                'position' => (int) $row->position,
                'user_id' => $row->user_id ? (int) $row->user_id : null,
                // status -1 is the locked seat in the rooms' own convention.
                'locked' => (int) $row->status === -1,
                'user_name' => $row->user_name,
                'user_image' => $row->user_image,
            ])
            ->all();

        return Common::apiResponse(true, '', ['seats' => $seats]);
    }

    private function isOnMicrophone(int $roomId, int $userId): bool
    {
        if (!Schema::hasTable('room_microphones')) {
            return false;
        }

        return DB::table('room_microphones')
            ->where('room_id', $roomId)
            ->where('user_id', $userId)
            ->exists();
    }
}
