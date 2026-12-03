<?php

namespace Modules\Gifts\Support;

use Illuminate\Support\Facades\DB;

/**
 * How many times each gift was sent, counted from the log of what was really sent (gift_logs: one row per receiver, giftNum units each), never from
 * a counter column: gifts.use_count is the popularity of the last week that a weekly job rewrites, so a gift that was sent a thousand times
 * showed 0 on the day the job had not looked at it yet. One query for any number of gifts, so a page of the list costs one read.
 */
final class GiftUsage
{
    /**
     * @param  list<int>  $giftIds
     * @return array<int,int> gift id => units sent in all, 0 for a gift that was never sent
     */
    public static function totals(array $giftIds): array
    {
        $giftIds = array_values(array_unique(array_map('intval', $giftIds)));
        if ($giftIds === []) {
            return [];
        }

        $sent = DB::table('gift_logs')->whereIn('giftId', $giftIds)->selectRaw('giftId, SUM(giftNum) as units')->groupBy('giftId')->pluck('units', 'giftId');

        return array_map(fn (int $id): int => (int) ($sent[$id] ?? 0), array_combine($giftIds, $giftIds));
    }
}
