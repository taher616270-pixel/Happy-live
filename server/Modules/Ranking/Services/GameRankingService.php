<?php

namespace Modules\Ranking\Services;

use Modules\Ranking\Repositories\RankingRepository;

/**
 * Games leaderboard: the games section of the unified RankingScoreService. The coins won are told by the games feature, live through
 * RankingFeed::gamePlayed (recordPlay) and, for a rebuild, through the ScoreHistory port (backfillFromDB), so this feature reads no
 * games table.
 */
class GameRankingService
{
    private const SECTION = 'games';

    public function __construct(
        private readonly RankingScoreService $scores = new RankingScoreService()
    ) {}

    /**
     * Called on every win credit. Credits the games section across all 4 buckets (hourly/daily/weekly/monthly).
     */
    public function recordPlay(int $userId, int $coins): void
    {
        if ($coins <= 0) return;

        $this->scores->add(self::SECTION, $userId, $coins);
    }

    /**
     * Rebuild a period's sorted set from what the games feature reports and swap it in atomically (temp key + RENAME), so re-runs
     * never double-count. The window is the live bucket's own (RankingScoreService::periodWindow), so the rebuilt set is the one
     * the live ZINCRBYs write into. A server without the games feature reports nothing: the set is rebuilt empty.
     */
    public function backfillFromDB(string $type = 'daily'): int
    {
        $period = in_array($type, RankingScoreService::PERIODS, true) ? $type : 'daily';

        $repo = app(RankingRepository::class);
        [$start, $end] = $repo->rankingPeriodWindow($period);

        return $this->scores->replaceBucket(self::SECTION, $period, $repo->sectionScores(self::SECTION, $start, $end));
    }
}
