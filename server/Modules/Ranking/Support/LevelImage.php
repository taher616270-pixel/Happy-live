<?php

declare(strict_types=1);

namespace Modules\Ranking\Support;

use App\Support\FeatureCalls;

/**
 * The level row a board row shows (the highest-starting row at that level on any ladder: what the base helper answered before the
 * levels moved to their feature). Without the levels feature nobody answers and the image is blank.
 */
final class LevelImage
{
    public static function forLevel(mixed $level): ?object
    {
        $ladders = FeatureCalls::call('levels.card', null, 'ladders');
        if (! is_iterable($ladders)) {
            return null;
        }
        $best = null;
        foreach ($ladders as $rows) {
            foreach ($rows as $row) {
                if ((int) $row->level === (int) $level && ($best === null || $row->exp > $best->exp)) {
                    $best = $row;
                }
            }
        }

        return $best;
    }
}
