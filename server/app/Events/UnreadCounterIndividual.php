<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
class UnreadCounterIndividual implements ShouldBroadcastNow
{
    use SerializesModels;

    /**
     * Create a new event instance.
     *
     * @return void
     */

    public $type, $user, $counter;

    /** @var array<string,mixed> more keys of the payload (an `updated` notice: type and counter always win) */
    public $extra;

    public function __construct($type, $user, $counter, array $extra = [])
    {
        $this->type = $type;
        $this->user = $user;
        $this->counter = $counter;
        $this->extra = $extra;
    }


    public function broadcastOn()
    {
        return [new \Illuminate\Broadcasting\PrivateChannel('user.' . $this->user?->id)];
    }
    public function broadcastAs()
    {
        return 'UnreadCounterIndividual';
    }

    public function broadcastWith(): array
    {
        return [
            'type' => $this->type,
            'counter'      => $this->counter ?? 1,
        ] + $this->extra;
    }
}
