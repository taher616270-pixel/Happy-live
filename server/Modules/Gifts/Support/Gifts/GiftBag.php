<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

/**
 * PORT GiftBag - how a feature puts gifts in a user's bag as a prize, without naming the gifts feature. The bag of gifts is the gifts
 * feature's (a user sends what he holds instead of paying coins); a prize that is a gift is handed over here. The gifts feature binds
 * the real one; a base without it gets {@see NullGiftBag}, which holds nothing and writes nothing.
 */
interface GiftBag
{
    /**
     * Puts gifts in bags, one INSERT for all the rows. Each row: `user_id`, `gift_id`, `quantity` (units, default 1) and `expire` (days
     * the units stay, 0 = for good, default 0), and the `created_at` / `updated_at` the caller stamps. A row of the same user and gift is
     * its own row (the bag sums them when it sends).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function grant(array $rows): void;
}
