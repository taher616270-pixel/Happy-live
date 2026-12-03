<?php

namespace Modules\Chat\Http\Repositories;

use Illuminate\Database\QueryException;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;

class ChatRepository
{
    public function getUserChatRooms(int $userId): array
    {
        return ChatRoom::where('user_id', $userId)
            ->orWhere('user_id2', $userId)
            ->pluck('id')
            ->toArray();
    }

    public function countMessagesByUserInRoom($chatRoomId, $userId)
    {
        return ChatMessage::ByUserInRoom($chatRoomId, $userId)->count();
    }

    public function createChatMessage($data)
    {
        try {
            return ChatMessage::create($data);
        } catch (QueryException $e) {
            if (! $this->isClientKeyDuplicate($e, $data)) {
                throw $e;
            }

            $existing = ChatMessage::where('chat_room_id', $data['chat_room_id'])
                ->where('client_key', $data['client_key'])
                ->first();

            if (! $existing) {
                throw $e;
            }

            return $existing;
        }
    }

    private function isClientKeyDuplicate(QueryException $e, array $data): bool
    {
        if (empty($data['client_key'])) {
            return false;
        }

        $errno = $e->errorInfo[1] ?? null;
        $sqlState = $e->errorInfo[0] ?? $e->getCode();

        $isIntegrityViolation = $errno === 1062 || (string) $sqlState === '23000';

        return $isIntegrityViolation
            && str_contains($e->getMessage(), 'uq_msg_room_client');
    }

    public function findChatMessageById($id)
    {
        return ChatMessage::find($id);
    }

    public function updateDeletedTimestamp(ChatMessage $message, $userId)
    {
        if ($message->user_id == $userId) {
            $message->user_1_deleted = now();
        } else {
            $message->user_2_deleted = now();
        }
        return $message->save();
    }

}
