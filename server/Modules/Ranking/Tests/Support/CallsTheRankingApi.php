<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Support;

use Laravel\Sanctum\Sanctum;
use Modules\Ranking\Services\RankingScoreService;

/** What the tests of the two ranking routes share: the url, a signed-in user, and a score board held in memory (a test box has no Redis). */
trait CallsTheRankingApi
{
    private function rankingUrl(string $path = ''): string
    {
        return '/api/ranking' . $path;
    }

    private function signIn(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($this->makeUser());
    }

    /** the board is the one this fake holds ([user id => score], in order), for every section and period */
    private function boardOf(array $scores): void
    {
        $this->app->instance(RankingScoreService::class, new class ($scores) extends RankingScoreService {
            public function __construct(private array $board)
            {
            }

            public function topN(string $section, string $period, int $limit = 10): array
            {
                $rows = [];
                foreach ($this->board as $member => $score) {
                    $rows[] = ['member' => (string) $member, 'score' => (float) $score];
                }

                return array_slice($rows, 0, $limit);
            }

            public function scoreAndRank(string $section, string $period, int|string $member): array
            {
                $rank = array_search((int) $member, array_keys($this->board), true);

                return $rank === false ? ['score' => 0.0, 'rank' => null] : ['score' => (float) $this->board[$member], 'rank' => $rank + 1];
            }

            public function gapToAbove(string $section, string $period, ?int $rank, float $score): ?float
            {
                return null;
            }
        });
    }
}
