<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * One in-room frame on the Agora layer, pushed to the room's private channel
 * (private-room.<id>, authorized in routes/channels.php to signed-in users
 * who are not banned from that room). This is the Agora layer's equivalent
 * of the UTD kit's data channel: chat lines, room data frames (gifts,
 * entrances, music) and moderation notices, nothing more.
 */
class AgoraRoomEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @param array<string, mixed> $payload */
    public function __construct(public int $roomId, public array $payload)
    {
    }

    public function broadcastOn()
    {
        return [new PrivateChannel('room.' . $this->roomId)];
    }

    public function broadcastAs()
    {
        return 'agora-room';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
