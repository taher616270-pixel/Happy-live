<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;

/** a base without the levels feature: no ladder, no level */
final class NullLevelTierCatalog implements LevelTierCatalog
{
    public function byType(int $type): array
    {
        return [];
    }

    public function find(int $type, int $level): ?LevelTierData
    {
        return null;
    }

    public function nextAfter(int $type, int $level): ?LevelTierData
    {
        return null;
    }

    public function levelForExp(int $type, int|float $exp): ?LevelTierData
    {
        return null;
    }
}
