<?php

namespace Modules\VoiceRooms\Gifts\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GiftBannerEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** the only keys that ever leave on the public ticker: the 14 the app reads (what the banner draws, and what opening it needs: the room as its public listing shows it) and the two of the strip it draws on (banner_img, banner_type: only when the gifts feature answers one); the same list as the in-room frame */
    public const KEYS = ['num_gift', 's_image', 'r_image', 'gift_img', 'is_password', 'place_id', 'room_owner_id', 'room_type', 'gift_price', 'room_name', 'room_cover', 'room_background', 'room_mode', 'room_uid', 'banner_img', 'banner_type'];

    public $gift;

    public string $broadcastQueue;

    /**
     *
     * @param array $gift
     */
    public function __construct($gift)
    {
        $gift = (array) $gift;
        // the app tells the banner of the room it is standing in by place_id (the in-room frame names it so)
        $gift['place_id'] ??= $gift['room_id'] ?? null;
        $this->gift = array_intersect_key($gift, array_flip(self::KEYS));
        $this->broadcastQueue = getLeastBusyQueue('heavyProcessing');

    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Illuminate\Broadcasting\Channel|array
     */
    public function broadcastOn()
    {
        return new Channel('ticker');
    }

    /**
     * The event's broadcast name.
     *
     * @return string
     */
    public function broadcastAs()
    {
        return 'Ticker';
    }

    /** The ticker payload: free JSON, `event` tells the app which banner it is. */
    public function broadcastWith()
    {
        return ['event' => 'gift_banner', 'gift' => $this->gift];
    }
}
