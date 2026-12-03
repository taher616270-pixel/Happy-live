<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The receivers of a gift in a room earned charisma. The room's charisma add-on keeps the per-room, per-receiver running totals and
 * answers by filling {@see $totals} (receiver id => the new total), which the gift frame carries; without the add-on it stays empty.
 */
final class RoomCharismaCredited
{
    use Dispatchable;

    /** @var array<int|string, int|float> receiver id => the new running total */
    public array $totals = [];

    /**
     * @param  array<int, int|float>  $byReceiver  receiver id => what he earned from this gift
     */
    public function __construct(
        public readonly int $roomId,
        public readonly array $byReceiver,
        /** the send's own key (sender + Idempotency-Key): a request run again after a deadlock credits once; null = no key, credited every time */
        public readonly ?string $onceKey = null,
    ) {
    }
}
