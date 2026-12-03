<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use App\Models\User;

/**
 * PORT DemoGifts - the one thing the demo-economy seeder needs of the gifts: a recorded gift at a place that moves the sender's coins and
 * writes the ledger row exactly as a live gift does, with the rankings feed switched off (demo rows must not inflate the live boards).
 * A base without the gifts feature gets {@see NullDemoGifts}: nothing is recorded.
 */
interface DemoGifts
{
    /** The demo gift to send (cheapest enabled non-lucky gift with a price), or null when there is none. */
    public function pick(): ?object;

    /**
     * Charges `$sender` `$total` coins for `$number` of `$gift` and records it to `$receiver` at the place `$kind`/`$placeId` (a registered gift place), `$columns` being the extra ledger columns of that place, without the rankings.
     */
    public function recordGift(User $sender, object $gift, int $number, int $total, User $receiver, string $kind, int $placeId, array $columns = []): void;
}
