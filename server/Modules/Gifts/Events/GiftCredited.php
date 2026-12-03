<?php

declare(strict_types=1);

namespace Modules\Gifts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A gift sent at a place was just credited to its receivers' diamonds (a gift paid out of the bag books none, so none of this fires for
 * it). Fired in the send's own transaction, before the gift_logs rows are written: whoever counts what a place earned adds `$total` now,
 * with the same lock order the send always had. `$total` is the price per receiver times the receivers. `$kind` and `$placeId` are the
 * place's own (the gifts know nothing else about it).
 */
final class GiftCredited
{
    use Dispatchable;

    public function __construct(
        public readonly string $kind,
        public readonly int $placeId,
        public readonly int|float $total,
    ) {
    }
}
