<?php

namespace Modules\Chat\Http\Services;

use Modules\Chat\Contracts\ChatInbox;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Repositories\ChatRepository;
use App\Models\User;

class ChatInboxService implements ChatInbox
{
    public function __construct(private readonly ChatMessageBatchService $batch)
    {
    }

    public function unreadCount(int $userId): int
    {
        return $this->unreadCountMany([$userId])[$userId];
    }

    public function unreadCountMany(array $userIds): array
    {
        $counts = [];
        foreach (array_unique(array_map('intval', $userIds)) as $id) {
            $rooms = ChatRoom::where('user_id', $id)->orWhere('user_id2', $id)->pluck('id')->toArray();
            $counts[$id] = ChatMessage::whereIn('chat_room_id', $rooms)
                ->where('user_id', 'not Like', $id)
                ->where('status', 'not Like', 'seen')
                ->count();
        }

        return $counts;
    }

    public function receivedCount(int $userId): int
    {
        return ChatMessage::where('user_id', $userId)->where('status', 'received')->count();
    }

    public function markDelivered(int $userId): void
    {
        $started = microtime(true);
        $roomIds = (new ChatRepository())->getUserChatRooms($userId);
        $lookup = microtime(true) - $started;

        if (count($roomIds) > 100 || $lookup > 5) {
            Log::warning('ChatInbox: slow chat room retrieval', [
                'user_id' => $userId,
                'chat_room_count' => count($roomIds),
                'retrieval_time' => round($lookup, 2) . 's',
            ]);
        }

        if ($roomIds === []) {
            return;
        }

        $started = microtime(true);
        $this->batch->markMessagesAsReceivedInBatch($roomIds, $userId);
        $took = microtime(true) - $started;

        if ($took > 10) {
            Log::warning('ChatInbox: slow batch processing', [
                'user_id' => $userId,
                'chat_room_count' => count($roomIds),
                'batch_time' => round($took, 2) . 's',
            ]);
        }
    }

    public function sendCard(int $senderId, int $receiverId, string $type, array $payload): ?int
    {
        if (! User::whereKey($senderId)->exists()) {
            return null;
        }

        try {
            return app(ChatCardService::class)->send($senderId, $receiverId, $type, $payload);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function card(int $messageId, string $type): ?array
    {
        $message = ChatMessage::find($messageId);
        if (! $message || $message->type != $type) {
            return null;
        }

        return json_decode($message->message, true) ?: [];
    }

    public function updateCard(int $messageId, array $payload): void
    {
        $message = ChatMessage::find($messageId);
        if ($message) {
            app(ChatCardService::class)->update($message, $payload);
        }
    }
}
