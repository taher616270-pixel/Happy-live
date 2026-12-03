<?php

namespace Modules\Chat\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class CardDeleteMessage implements ShouldBroadcastNow
{
    use SerializesModels;

    public $chat , $user2;
    public function __construct($chat , $user2)
    {
        $this->chat = $chat;
        $this->user2 = $user2;

    }

    public function broadcastOn()
    {
        return [\Modules\Chat\Support\ChatChannels::user($this->user2)];
    }

    public function broadcastAs()
    {
        return 'card-delete-message';
    }

    public function broadcastWith() : array
    {
        $signal = (array) $this->chat;

        return [
            'chat_room_id' => (int) ($signal['chat_room_id'] ?? 0),
            'server_seq' => isset($signal['server_seq']) ? (int) $signal['server_seq'] : null,
            'unread' => (int) ($signal['unread'] ?? 0),
        ];
    }
}
