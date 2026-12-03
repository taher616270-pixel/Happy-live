<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use Modules\Levels\Contracts\LevelTierCatalog;

/**
 * The level row a gift chat line shows next to a sender / receiver (moved from MiscHelperService::getImageTotalReceiverOrSender as it was).
 */
final class LevelImageByAmount
{
    public static function find($amount)
    {
        // the highest-starting row at that level on ANY ladder (1 receiver, 2 sender, 3-5 place/charge...): what
        // `level = x ORDER BY exp DESC` asked of the whole table
        // the levels feature is optional: without it nobody answers its calls and a chat line has no level image
        if (! \App\Support\FeatureCalls::has('levels.tier_image')) {
            return null;
        }

        $catalog = app(LevelTierCatalog::class);
        $best = null;
        foreach ([1, 2, 3, 4, 5] as $type) {
            $row = $catalog->find($type, (int) $amount);
            if ($row !== null && ($best === null || $row->exp > $best->exp)) {
                $best = $row;
            }
        }

        return $best;
    }
}
