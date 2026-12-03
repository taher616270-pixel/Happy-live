<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Services\BanGuard;
use Illuminate\Http\JsonResponse;
use Modules\VoiceRooms\Domain\Services\EnterRoomService;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;
use Modules\VoiceRooms\Repositories\RoomBlacklistRepository;
use Modules\VoiceRooms\Support\RoomBans;
use Modules\VoiceRooms\Services\RoomRankBoard;

/** POST ranking/one-room: the rank sheet of one room (`roomId`; `class` 1 diamonds / 2 coins; `type` 1 today / 2 week / 3 month). */
class RoomRankController extends Controller
{
    public function board(Request $request, RoomRankBoard $board)
    {
        $validator = Validator::make($request->all(), [
            'roomId' => ['required', 'integer', 'min:1'],
            'class' => ['nullable', 'integer', Rule::in(RoomRankBoard::CLASSES)],
            'type' => ['nullable', 'integer', Rule::in(RoomRankBoard::PERIODS)],
            'is_home' => ['nullable'],
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, 'Parameter error', null, 422);
        }

        $roomId = (int) $request->input('roomId');
        $room = Room::find($roomId);
        if (! $room) {
            return Common::apiResponse(0, 'Parameter error', null, 422);
        }
        if ($refusal = $this->refusal($request->user(), $room)) {
            return $refusal;
        }

        $data = $board->build(
            $request->user(),
            $roomId,
            (int) ($request->input('class') ?: 1),
            (int) ($request->input('type') ?: 1),
            $request->boolean('is_home') ? 3 : 20,
        );

        return Common::apiResponse(1, '', $data);
    }

    /**
     * Who is in a room is the room's: the sheet answers the people the room lets in and no others, by the doors of entering it: a person the
     * app bars from rooms, a closed room, a person the room blacklisted, and a locked room (its owner, its admins and the people already in
     * it may read it; the password is the key to the door, not to the sheet).
     */
    private function refusal(User $user, Room $room): ?JsonResponse
    {
        $guard = app(BanGuard::class);
        if ($ban = RoomBans::entryRestriction($guard, $user, $room)) {
            return $guard->restrictionRefusal($ban);
        }
        if ($closed = app(EnterRoomService::class)->checkRoomBan($user, $room)) {
            return $closed;
        }

        $mine = (int) $room->uid === (int) $user->id;
        if (! $mine && app(RoomBlacklistRepository::class)->isBlacklisted($room->id, $user->id)) {
            return Common::apiResponse(0, __('voicerooms::api.youAreBannedFromRoom'), null, 403);
        }
        if ($room->room_pass && ! $mine) {
            $admin = in_array((string) $user->id, array_map('trim', explode(',', (string) $room->room_admin)), true);
            $inside = RoomVisitor::where('room_id', $room->id)->where('user_id', $user->id)->exists();
            if (! $admin && ! $inside) {
                return Common::apiResponse(0, __('The room is locked, please enter the password'), null, 403);
            }
        }

        return null;
    }
}
