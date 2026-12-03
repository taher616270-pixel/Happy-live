<?php

namespace Modules\Chat\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class ReactMessageEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $message ;
    public $user2 ;
    public $check_room ;
    public function __construct($message ,$user2 ,$check_room)
    {
        $this->message = $message;
        $this->user2 = $user2;
        $this->check_room = $check_room;
    }

    public function broadcastOn()
    {
        return array_values(array_filter([\Modules\Chat\Support\ChatChannels::forRoom($this->check_room)]));
    }

    public function broadcastAs()
    {
        return 'react-event';
    }

    public function broadcastWith() : array
    {
        return (array) $this->message;
    }
}
