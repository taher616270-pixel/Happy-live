<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Events;

use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A gift's value counts toward the room's daily gift total (what the room boom is made of). Fired in a normal send's transaction, and
 * by the lucky job for the host cut. The listener (the room-boom add-on) applies its own rules: only an audio room counts, and the
 * boom setting picks between the boom cycle and the plain daily total. `$room` is set when the sender already holds the room.
 */
final class RoomGiftCounted
{
    use Dispatchable;

    public function __construct(
        public readonly int $roomId,
        public readonly string $roomType,
        public readonly int $senderId,
        public readonly int|float $total,
        public readonly ?GiftRoom $room = null,
    ) {
    }
}
