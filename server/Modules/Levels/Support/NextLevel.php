<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use Modules\Levels\Contracts\LevelTierCatalog;

/**
 * "What level comes after this one on that ladder?" for a base screen, asked of the LevelTierCatalog port (so the base never
 * names the levels feature's model). The answer the profile has always shown: the level right above, or - at the top of the
 * ladder - the top level itself; 0 when this install has no such ladder.
 */
final class NextLevel
{
    public static function of(int $type, int $level): int
    {
        $catalog = app(LevelTierCatalog::class);

        $next = $catalog->nextAfter($type, $level);
        if ($next !== null) {
            return $next->level;
        }

        $ladder = $catalog->byType($type);

        return $ladder === [] ? 0 : (int) end($ladder)->level;
    }
}
