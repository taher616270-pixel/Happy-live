<?php

namespace Modules\Chat\Http\Services;

use Carbon\Carbon;
use Modules\Chat\Entities\ChatRoom;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Events\DeleteMessage;
use Modules\Chat\Events\CardDeleteMessage;
use Modules\Chat\Http\Repositories\ChatRepository;
use Modules\Chat\Http\Resources\ChatRoomResource;

class ChatService
{
    protected $chatRepository;

    public function __construct(ChatRepository $chatRepository)
    {
        $this->chatRepository = $chatRepository;
    }

    public function isUserBlocked($userId, $fromUserId)
    {
        return (bool) \App\Support\FeatureCalls::call('profile.is_blocked', false, (int) $userId, (int) $fromUserId)
            || \App\Support\AccessGates::denies('dm.open', (int) $userId, (int) $fromUserId);
    }

    public function countMessagesByUserInRoom($chatRoomId, $userId)
    {
        return $this->chatRepository->countMessagesByUserInRoom($chatRoomId, $userId);
    }

    public function createChatMessage(array $data)
    {
        return $this->chatRepository->createChatMessage($data);
    }

    public function discardIfUnsequenced(int $messageId): void
    {
        $row = \Modules\Chat\Entities\ChatMessage::find($messageId);
        if ($row === null || $row->server_seq !== null) {
            return;
        }

        if ($row->forwarded) {
            $copies = \Modules\Chat\Entities\MessageAlbum::where('chat_message_id', $messageId)->get(['file', 'frame'])
                ->flatMap(fn ($album) => [$album->getRawOriginal('file'), $album->getRawOriginal('frame')])->filter()->values()->all();
            \Illuminate\Support\Facades\Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($copies);
        }

        \Modules\Chat\Entities\MessageAlbum::where('chat_message_id', $messageId)->delete();
        \Modules\Chat\Entities\MessageReplay::where('message_id', $messageId)->delete();
        $row->delete();
    }

    public function updateMessage($messageId, $newMessage, $user)
    {
        $text = trim((string) $newMessage);
        if ($text === '') {
            return ['status' => 422, 'message' => __('A message cannot be empty')];
        }

        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($messageId, $text, $user) {
            $message = \Modules\Chat\Entities\ChatMessage::whereKey((int) $messageId)->lockForUpdate()->first();

            if (! $message || (int) $message->user_id !== (int) $user->id || \Modules\Chat\Support\DeletedMessages::byViewer($message, (int) $user->id)) {
                return ['status' => 404, 'message' => __('Unauthorized')];
            }

            $room = ChatRoom::find($message->chat_room_id);
            if ($room === null || ! \Modules\Chat\Support\RoomKinds::isDirect($room) || ! \Modules\Chat\Support\MessageEdit::isText($message)) {
                return ['status' => 422, 'message' => __('Only a text message can be edited')];
            }

            if (! \Modules\Chat\Support\MessageEdit::windowOpen($message, \Modules\Chat\Support\MessageEdit::windowMinutes())) {
                return ['status' => 422, 'message' => __('The time to edit this message has passed')];
            }

            $other = (int) $room->user_id === (int) $user->id ? (int) $room->user_id2 : (int) $room->user_id;
            if ($this->isUserBlocked($user->id, $other)) {
                return ['status' => 403, 'message' => __('chat::api_responses.blocked')];
            }

            return ['row' => $message, 'room' => $room, 'fetch' => \Modules\Chat\Support\MessageEdit::apply($message, $text)];
        });

        if (! isset($result['row'])) {
            return $result;
        }

        $message = $result['row'];
        if ($result['fetch'] !== null) {
            \Modules\Chat\Support\MessageEdit::tellPair($message, $result['room']);
            if ($result['fetch']) {
                \Modules\Chat\Support\MessageEdit::fetchCard($message);
            }
        }

        return $message;
    }


    public function deleteMessages(array $ids, $user)
    {
        $chatRoomId = null;

        if ($refusal = \Modules\Chat\Support\ChatGiftPlace::refusesDelete($ids)) {
            return $refusal;
        }

        foreach ($ids as $id) {
            $message = $this->chatRepository->findChatMessageById((int)$id);

            if (!$message || $message->user_id !== $user->id) {
                return [
                    'status' => 404,
                    'message' => __('Unauthorized or message not found'),
                ];
            }

            if (!Carbon::parse($message->created_at)->greaterThanOrEqualTo(now()->subDay())) {
                return [
                    'status' => 404,
                    'message' => __('Deletion is permissible within a day after sending.'),
                ];
            }

            $chatRoomId = $message->chat_room_id;
            $message->user_1_deleted = now();

            $message->user_2_deleted = now();
            $message->save();
        }

        $chatRoom = ChatRoom::find($chatRoomId);
        $otherUser = $chatRoom->user_id === $user->id
            ? $chatRoom->user_id2
            : $chatRoom->user_id;

        $roomResource = new ChatRoomResource($chatRoom);

        try {
            Event::dispatch(new DeleteMessage($ids, $otherUser, $roomResource));
            $unreadForTheOtherSide = \Modules\Chat\Entities\ChatMessage::where('chat_room_id', $chatRoom->id)->where('user_id', '!=', $otherUser)->where('status', '!=', 'seen')->count();
            Event::dispatch(new CardDeleteMessage(['chat_room_id' => (int) $chatRoom->id, 'server_seq' => $chatRoom->last_seq !== null ? (int) $chatRoom->last_seq : null, 'unread' => $unreadForTheOtherSide], $otherUser));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('DeleteMessage failed to publish', ['room_id' => $chatRoomId, 'error' => $e->getMessage()]);
        }

        return [
            'status' => 200,
            'message' => __('Messages deleted successfully'),
        ];
    }

    public function deleteForUser(array $ids, $user)
    {
        foreach ($ids as $id) {
            $message = $this->chatRepository->findChatMessageById($id);

            if (!$message) {
                return [
                    'status' => 404,
                    'message' => __('Message not found'),
                ];
            }

            $chatRoom = ChatRoom::find($message->chat_room_id);

            if (!$chatRoom || ($chatRoom->user_id !== $user->id && $chatRoom->user_id2 !== $user->id)) {
                return [
                    'status' => 404,
                    'message' => __('Unauthorized access to the message'),
                ];
            }

            $this->chatRepository->updateDeletedTimestamp($message, $user->id);
        }

        return [
            'status' => 200,
            'message' => __('Messages marked as deleted'),
        ];
    }
}
