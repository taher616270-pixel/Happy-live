<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Helpers\Common;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Domain\Services\RoomPrivateComments;
use Modules\VoiceRooms\Domain\Services\RoomSettingsWriter;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Concerns\RoomFailureMessage;
use Throwable;

/**
 * Keeping the room in order: the block list, writing and comments, and the private comment.
 */
class RoomModerationController extends Controller
{
    use RoomFailureMessage;

    protected $comments;
    protected $settings;

    public function __construct(
        RoomPrivateComments $comments,
        RoomSettingsWriter $settings,
    ) {
        $this->comments = $comments;
        $this->settings = $settings;
    }

    public function blackList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'room_id'        => 'required|integer|exists:rooms,id',

        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }
        try {
            $userId = $request->user()->id;
            $room = Room::findOrFail($request->room_id);
            if (!\Modules\VoiceRooms\Helpers\RoomHelper::checkUserIsAdminOrOwner($room->room_admin ?? '', $room->uid)) {
                return Common::apiResponse(0, 'you do not have permission', null, 403);
            }
            // Authoritative, valid-only (active + non-expired) banned user ids. The old
            // explode(room_black) returned "userId#timestamp" tokens, so whereIn never
            // matched and expired/timed bans were shown as still active.
            $blacklistRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);
            $ids = $blacklistRepo->getBlacklistedUserIds($room->id);
            $data = UserResource::collection(User::query()->whereIn('id', $ids)->get());
            return   Common::apiResponse(true, '', $data, 200);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }
    }

    public function addBlock(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'room_id' => 'required|integer|exists:rooms,id',
            'user_id' => 'required|integer|exists:users,id',
            'duration' => 'nullable|integer|min:60', // Duration in seconds, minimum 60 seconds
            'reason' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }

        try {
            $userId = $request->user()->id;
            $room = Room::with('roomVisitors')->findOrFail($request->room_id);
            $userToBlock = $request->user_id;
            $roomVisitors = $room->roomVisitors->pluck('user_id')->toArray();

            // A user already blocked is no longer among the visitors (the block takes him out), and is answered "already blocked" below.
            if (!in_array($userToBlock, $roomVisitors) && !app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class)->isBlacklisted($room->id, (int) $userToBlock)) {
                return Common::apiResponse(0, 'This user is not in this room', null, 404);
            }

            // Owner or an admin with the ban_users power may ban; owner immune.
            if (!\Modules\VoiceRooms\Helpers\RoomHelper::can((int) $room->id, 'ban_users')) {
                return Common::apiResponse(0, 'You do not have permission to perform this action', null, 403);
            }
            if ($userToBlock == $room->uid) {
                return Common::apiResponse(0, 'cant block this user', null, 422);
            }
            // #735: add-block had no protection check at all
            if (\Modules\VoiceRooms\Support\VipRoomPrivileges::banProtected((int) $userToBlock)) {
                return Common::apiResponse(0, 'cant block this user', null, 422);
            }

            $blacklistRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);

            // Check if the user is already blacklisted
            if ($blacklistRepo->isBlacklisted($room->id, $userToBlock)) {
                return Common::apiResponse(0, 'This user is already in the blacklist', null, 400);
            }

            // Add the user to the blacklist (dual-write to both new table and legacy column)
            $duration = $request->duration; // null for permanent ban
            $reason = $request->reason;

            $blacklistRepo->addBan($room->id, $userToBlock, $userId, $duration, $reason);
            // Out of the room at once, and kept out by the engine for the time (null = until the block is removed).
            app(\Modules\VoiceRooms\Domain\Services\RoomExpulsion::class)->expel($room, (int) $userToBlock, $duration ? (int) $duration : null);

            return Common::apiResponse(true, 'User added to the blacklist', null, 200);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }
    }

    public function removeBlock(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'room_id' => 'required|integer|exists:rooms,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }

        try {
            $userId = $request->user()->id;
            $room = Room::findOrFail($request->room_id);

            // Owner or an admin with the ban_users power may unban.
            if (!\Modules\VoiceRooms\Helpers\RoomHelper::can((int) $room->id, 'ban_users')) {
                return Common::apiResponse(0, 'you do not have permission', null, 403);
            }

            $blacklistRepo = app(\Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class);
            $userToRemove = $request->user_id;

            // Check if user is in blacklist
            if (!$blacklistRepo->isBlacklisted($room->id, $userToRemove)) {
                return Common::apiResponse(0, 'this user not in black list', null, 400);
            }

            // Remove from blacklist (dual-write to both new table and legacy column)
            // The engine first: when it does not take the unban the block stays on the list (and in the app's list), so the admin can do it again.
            if (!app(\Modules\VoiceRooms\Domain\Services\RoomExpulsion::class)->lift($room, (int) $userToRemove)) {
                return Common::apiResponse(0, 'The engine did not lift the ban, try again', null, 502);
            }
            $blacklistRepo->removeBan($room->id, $userToRemove);

            return Common::apiResponse(true, 'block removed', null, 200);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }
    }

    public function disable_writing(Request $request, $room_id)
    {
        $user_id = Auth::id();
        try {
            $room = $this->settings->disableWriting($room_id, $user_id);
        } catch (\Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException $e) {
            // Fixed, translated message only - never $e->getMessage().
            return Common::apiResponse(0, __('you don not have permission'), null, 422);
        } catch (Throwable $e) {
            // Any other failure (DB/schema error, missing table on a client
            // that hasn't migrated, etc.) is a server bug, not "no
            // permission" - and must never carry $e->getMessage() (query
            // text, table/column names) back to the client.
            Log::error('disableWriting failed', [
                'room_id' => $room_id,
                'user_id' => $user_id,
                'error'   => $e->getMessage(),
            ]);
            return Common::apiResponse(0, 'Something went wrong', null, 500);
        }
        $ms = [
            'messageContent' => [
                'message' => 'banRoomWriting',
                'userId' => $user_id,
                'writing_disabled' => $room->writing_disabled
            ]
        ];

        RoomData::sendToStream('SendCustomCommand', $room->id, $room->uid, json_encode($ms));

        return Common::apiResponse(
            1,
            'writing permission is changed',
            [
                "room_id" => $room->id,
                "writing_disabled" => $room->writing_disabled
            ],
            200
        );
    }

    public function commentStatus($roomId, Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }
        try {
            $result = $this->settings->commentStatus($roomId, $request);

            $message = ($result == 1) ? 'comment_closed' : 'comment_opened';

            return Common::apiResponse(true, "voicerooms::messages.$message", [], 200);
        } catch (\Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException $e) {
            // Fixed, translated message only - never $e->getMessage().
            return Common::apiResponse(0, __('you don not have permission'), null, 422);
        } catch (Throwable $e) {
            Log::error('commentStatus failed', [
                'room_id' => $roomId,
                'user_id' => $request->user()?->id,
                'error'   => $e->getMessage(),
            ]);
            return Common::apiResponse(0, 'Something went wrong', null, 500);
        }
    }

    public function chatTabs($roomId, Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors(), 422);
        }
        try {
            $enabled = $this->settings->chatTabs($roomId, $request->boolean('status'));

            return Common::apiResponse(true, '', ['chat_tabs_enabled' => $enabled], 200);
        } catch (\Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException $e) {
            return Common::apiResponse(0, __('you don not have permission'), null, 403);
        } catch (Throwable $e) {
            Log::error('chatTabs failed', [
                'room_id' => $roomId,
                'user_id' => $request->user()?->id,
                'error'   => $e->getMessage(),
            ]);
            return Common::apiResponse(0, 'Something went wrong', null, 500);
        }
    }

    public function sendPrivateComment(Request $request, int $ownerId)
    {
        $validator = Validator::make($request->all(), [
            "message" => "required",
            "to_user_id" => "required|exists:users,id",
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, implode(' , ', $validator->errors()->all()), $validator->errors(), 422);
        }

        //user id how send and recieved this message
        $fromUser = Auth::user();
        $fromUserId      = $fromUser->id;
        $toUserId        = $request->to_user_id;
        $message = $request->message;
        try {
            [$toUser, $price] =   $this->comments->privateComment($toUserId, $message, $ownerId, $fromUser);
        } catch (Exception $e) {
            $message = $this->roomFailureMessage($e, 'RoomController: request failed');
            return Common::apiResponse(0, $message, null, 422);
        }
        return Common::apiResponse(true, 'success', [
            'message' => (@$toUser->name ?? 'name') . ': ' . $message,
            'price' => $price,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
        ]);
    }
}
