<?php

namespace Modules\Chat\Jobs;

use App\Services\RealtimeGate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\ChatChannels;
use Modules\Chat\Support\ChatRealtime;

class BroadcastChatMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private int $chatRoomId,
        private int $senderId,
        private ?int $user2Id,
        private array $messagePayload,
        private array $roomPayload,
        private ?string $socketId = null,
    ) {
    }

    public function handle(): void
    {
        $room = ChatRoom::find($this->chatRoomId);

        if (! $room || ! $this->user2Id || RealtimeGate::banned($this->user2Id)) {
            return;
        }

        try {
            ChatRealtime::batch([
                [ChatRealtime::name(ChatChannels::forRoom($room)), 'message', $this->messagePayload, $this->socketId],
                ChatRealtime::listSignal(
                    $this->user2Id,
                    $this->chatRoomId,
                    isset($this->messagePayload['server_seq']) ? (int) $this->messagePayload['server_seq'] : null,
                    (int) ($this->roomPayload['unread_message'] ?? 1),
                ),
            ]);
        } catch (\Throwable $e) {
            Log::warning('BroadcastChatMessage failed', [
                'chat_room_id' => $this->chatRoomId,
                'user2_id' => $this->user2Id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
