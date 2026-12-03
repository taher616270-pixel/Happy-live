<?php

declare(strict_types=1);

namespace Modules\Ranking\Support;

use Modules\Ranking\Ports\RankingFeed;
use Modules\Ranking\Services\GameRankingService;
use Modules\Ranking\Services\RankingScoreService;

/** the ranking feature's side of the base's RankingFeed port: the Redis score service and the games board */
final class ScoreFeed implements RankingFeed
{
    public function add(string $section, int|string $member, int|float|string $points): void
    {
        app(RankingScoreService::class)->add($section, $member, $points);
    }

    public function addBatch(array $bySection): void
    {
        app(RankingScoreService::class)->addBatch($bySection);
    }

    public function gamePlayed(int $userId, int $coins): void
    {
        app(GameRankingService::class)->recordPlay($userId, $coins);
    }
}
