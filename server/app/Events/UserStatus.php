<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A user's status flags pushed to his own app (private channel private-status-user.<id>, authorized to its owner only, event status-user). The flags are whatever the features
 * that own them put in $status; the wire keys are the ones the app reads.
 */
class UserStatus implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @param array<string, mixed> $status */
    public function __construct(public array $status, public $user_id)
    {
    }

    public function broadcastOn()
    {
        return [new PrivateChannel('status-user.' . $this->user_id)];
    }

    public function broadcastAs()
    {
        return 'status-user';
    }

    public function broadcastWith(): array
    {
        return $this->status;
    }
}