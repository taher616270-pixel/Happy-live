<?php

namespace Modules\Gifts\Entities;

use Modules\Gifts\Entities\Builders\CachedGiftSummaryBuilder;

/**
 * The gift_logs table as the Gift Summary screen reads it: the same rows, but its paginated
 * aggregates come from a 5-minute cache (see Modules\Gifts\Support\GiftSummaryCache).
 */
class GiftLogSummary extends GiftLog
{
    public function newEloquentBuilder($query)
    {
        return new CachedGiftSummaryBuilder($query);
    }
}
