<?php

declare(strict_types=1);

namespace Modules\Gifts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A gift was written to the ledger and the money has committed (dispatched after the commit of the send). The place that sent it, and
 * anyone who follows gifts, reads it without naming the gifts: `$kind` and `$placeId` are the place's own, `$total` is the price per
 * receiver (price x number), `$batchKey` is the key every ledger row of the send shares.
 */
final class GiftSent
{
    use Dispatchable;

    /** @param list<int> $receiverIds */
    public function __construct(
        public readonly string $kind,
        public readonly int $placeId,
        public readonly int $senderId,
        public readonly array $receiverIds,
        public readonly int $giftId,
        public readonly int $number,
        public readonly int|float $total,
        public readonly string $batchKey,
    ) {
    }
}
