<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Events;

use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A normal gift was charged and is being written in a room. Fired in the send's own transaction; the listener decides what is queued
 * after the commit (the room PK add-on scores the receivers' team when the room has a running PK). `$perReceiver` is the gift's list
 * price times the number sent, what ONE receiver is credited.
 */
final class RoomGiftSent
{
    use Dispatchable;

    /**
     * @param  list<int|string>  $receiverIds
     */
    public function __construct(
        public readonly GiftRoom $room,
        public readonly int $senderId,
        public readonly array $receiverIds,
        public readonly int|float $perReceiver,
    ) {
    }
}
