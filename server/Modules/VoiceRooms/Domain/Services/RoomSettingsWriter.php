<?php

namespace Modules\VoiceRooms\Domain\Services;

use Illuminate\Support\Facades\Log;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException;

/**
 * Changing what a room says about itself: its password, image, writing and comment switches, chat tabs, and the owner/admin check.
 */
class RoomSettingsWriter
{
    public function __construct(
        private readonly RoomRepository $repository,
        private readonly RoomReads $reads,
    ) {}

    public function changePasswordRoom($ownerId = null, $roomId = null, $userId = null)
    {
        $room = $roomId
            ? $this->repository->findById($roomId)
            : $this->repository->findRoomUserEnableAudio($ownerId);
        if (!$room) {
            return $room;
        }

        // Owner-only. EnteranceController::update() is the only other live
        // writer of room_pass, and it is owner-only too (line 407). Letting an
        // admin CLEAR the password here would be a one-way privilege: that
        // same admin has no path to set it back, so this would be a new
        // escalation, not parity with an existing writer. (RoomRepoService::
        // update()/RoomController::update0() also touch room_pass, but
        // update0() has no route - dead code, not a live sibling.)
        if ($userId != $room->uid) {
            Log::error('changePasswordRoom: unauthorized attempt to clear room password', [
                'user_id'  => $userId,
                'owner_id' => $ownerId,
                'room_id'  => $room->id,
            ]);
            throw new RoomPermissionDeniedException(__('you don not have permission'));
        }

        $room->room_pass = '';
        $this->repository->updateRoomUser($room);
        return  $room;
    }

    public function changeRoomImage($ownerId, $userId)
    {
        $room =    $this->reads->findRoomUser($ownerId);

        if (!$room) throw new \Exception(__('room not found'));
        if ($userId != $room->uid) {
            Log::error('changeRoomImage: unauthorized attempt to change another room\'s image', [
                'user_id'  => $userId,
                'owner_id' => $ownerId,
                'room_id'  => $room->id,
            ]);
            throw new RoomPermissionDeniedException(__('you don not have permission'));
        }
        $room->enableSaving = false;
        $room->is_pk_custom = true;
        $this->repository->updateRoomUser($room);
        return $room;
    }

    public function disableWriting($roomId, $userId)
    {
        $room = $this->reads->findRoom($roomId);
        if (!$room) {
            throw new \Exception(__('voicerooms::api_responses.room_not_found'));
        }

        // Silencing the whole room's chat is a granular admin power
        // (manage_chat, one of RoomHelper::can()'s 9), same tier as
        // kick/ban - not the unrestricted "owner or any admin" used for
        // simple content toggles. An admin scoped to e.g. `music` only
        // must not be able to shut every viewer up.
        if (!\Modules\VoiceRooms\Helpers\RoomHelper::can((int) $room->id, 'manage_chat')) {
            Log::error('disableWriting: unauthorized attempt to toggle room writing', [
                'user_id' => $userId,
                'room_id' => $roomId,
            ]);
            throw new RoomPermissionDeniedException(__('you don not have permission'));
        }

        $room->writing_disabled = !$room->writing_disabled;
        $this->repository->updateRoomUser($room);
        return $room;
    }

    /**
     * @throws \Exception
     */
    public function commentStatus($roomId, $request): bool
    {
        $room = $this->repository->findRoom($roomId);

        if (!$room)  throw new \Exception(__('room not founded'));

        // Same gate as disableWriting() (its sibling: both close the room's
        // chat, one via banner comments, one via mic-side writing, and both
        // reach the same viewers through the same enter-room payload) -
        // manage_chat, not "owner or any admin".
        if (!\Modules\VoiceRooms\Helpers\RoomHelper::can((int) $room->id, 'manage_chat')) {
            Log::error('commentStatus: unauthorized attempt to toggle room comments', [
                'user_id' => auth()->id(),
                'room_id' => $roomId,
            ]);
            throw new RoomPermissionDeniedException(__('you don not have permission'));
        }

        $room->update(['is_comment_closed' => $request['status']]);

        return $room->is_comment_closed;
    }

    /**
     * Owner-only switch for the chat tab bar (All / Chat / Games / Gifts). Unlike commentStatus() it is the owner's own
     * room setting, not a moderation power, so admins are refused. Writes the boolean explicitly: false is a real value.
     */
    public function chatTabs($roomId, bool $enabled): bool
    {
        $room = $this->repository->findRoom($roomId);

        if (!$room) throw new \Exception(__('room not founded'));

        if ((int) $room->uid !== (int) auth()->id()) {
            Log::error('chatTabs: unauthorized attempt to toggle room chat tabs', [
                'user_id' => auth()->id(),
                'room_id' => $roomId,
            ]);
            throw new RoomPermissionDeniedException(__('you don not have permission'));
        }

        $room->update(['chat_tabs_enabled' => $enabled]);

        return (bool) $room->chat_tabs_enabled;
    }

    public function adminOwner($request, $user)
    {
        $adminOnlyTypes = ['clear_chat', 'music'];
        $room = $this->reads->findRoom($request->room_id);

        if (!$room) {
            throw new \Exception(__('room not found'));
        }

        $isRoomOwner = $user->id === $room->uid;

        if (in_array($request->type, $adminOnlyTypes)) {
            $adminIds = array_filter(explode(',', (string) $room->room_admin));

            // Clean whitespace and remove empty strings
            $adminIds = array_unique(array_map('trim', $adminIds));

            return in_array($user->id, $adminIds) || $isRoomOwner;
        }

        return $isRoomOwner;
    }
}
