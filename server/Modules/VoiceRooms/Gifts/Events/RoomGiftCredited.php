<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A gift sent in a room was just credited to its receivers' diamonds (a gift paid out of the bag books none, so none of this fires for
 * it). Fired in the send's own transaction, before the gift_logs rows are written: whoever counts what a room earned (the room-target
 * add-on) adds `$total` now, with the same lock order the send always had. `$total` is the price per receiver times the receivers.
 */
final class RoomGiftCredited
{
    use Dispatchable;

    public function __construct(
        public readonly int $roomId,
        public readonly int|float $total,
    ) {
    }
}
