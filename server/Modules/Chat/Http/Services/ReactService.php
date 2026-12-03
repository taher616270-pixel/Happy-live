<?php

namespace Modules\Chat\Http\Services;

use Modules\Chat\Support\RoomKinds;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Events\ReactMessageEvent;
use Modules\Chat\Http\Repositories\ReactRepository;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\ChatRoomResource;

class ReactService
{
    protected $reactRepository;

    public function __construct(ReactRepository $reactRepository)
    {
        $this->reactRepository = $reactRepository;
    }

    public function handleReact($user, $messageId, $reactType)
    {
        $message = ChatMessage::find($messageId);
        if (!$message) {
            return ['status' => 404, 'message' => __('Message not found')];
        }

        $chatRoom = ChatRoom::find($message->chat_room_id);
        if (!$chatRoom) {
            return ['status' => 404, 'message' => __('Chat room not found')];
        }

        if (! $this->mayReact((int) $user->id, $chatRoom)) {
            return ['status' => 404, 'message' => __('Message not found')];
        }

        if (! app(RoomKinds::class)->allowsReactions($chatRoom)) {
            return ['status' => 403, 'message' => __('Reactions are off in this room')];
        }

        $existingReact = $this->reactRepository->findExistingReact($chatRoom->id, $messageId, $user->id);
        $status = null;

        if ($existingReact && $existingReact->react == $reactType) {
            $this->reactRepository->deleteReact($existingReact);
            $status = 'react removed';
        } elseif ($existingReact && $existingReact->react !== $reactType) {
            $this->reactRepository->deleteReact($existingReact);
            $this->reactRepository->createReact([
                'chat_message_id' => $messageId,
                'chat_room_id' => $chatRoom->id,
                'user_id' => $user->id,
                'react' => $reactType,
            ]);
            $status = 'react changed';
        } else {
            $this->reactRepository->createReact([
                'chat_message_id' => $messageId,
                'chat_room_id' => $chatRoom->id,
                'user_id' => $user->id,
                'react' => $reactType,
            ]);
            $status = 'react added';
        }

        $otherUser = $chatRoom->user_id === $user->id
            ? $chatRoom->user_id2
            : $chatRoom->user_id;

        $eventData = [
            'message' => $message,
            'user' => $otherUser,
            'room' => $chatRoom,
        ];

        $messageResource = new ChatMessageResource($message);
        $pushedResource = (new ChatMessageResource($message))->forEveryone();
        $roomResource = new ChatRoomResource($chatRoom);

        try {
            if (app(RoomKinds::class)->fanOutReaction($chatRoom, (array) $pushedResource->toResponse(request())->getData(true)['data'])) {
                return ['status' => 200, 'react' => $status, 'message' => $messageResource];
            }
            event(new ReactMessageEvent($pushedResource->toResponse(request())->getData()->data, $eventData['user'], $roomResource));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ReactMessageEvent failed to publish', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }

        return ['status' => 200, 'react' => $status, 'message' => $messageResource];
    }

    private function mayReact(int $userId, ChatRoom $room): bool
    {
        $inGroup = app(RoomKinds::class)->memberMaySeeRoom($userId, (int) $room->id);
        if ($inGroup !== null) {
            return $inGroup;
        }

        return in_array($userId, [(int) $room->user_id, (int) $room->user_id2], true);
    }
}
