<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Modules\Ranking\Ports\ScoreHistories;
use Modules\Ranking\Ports\ScoreHistory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Artisan;
use Modules\Ranking\Services\GameRankingService;
use Modules\Ranking\Services\RankingScoreService;
use Tests\TestCase;

/**
 * `ranking:backfill` and `game:backfill-ranking` rebuild a board from what the producers of its points report (the ScoreHistory port):
 * the games board goes through the same watermark-and-gap-tail rebuild as every other board, and a section nobody produces is rebuilt
 * empty with no error. Redis is replaced by a recording score service, so the test needs neither Redis nor a table of any producer.
 */
final class RankingBackfillFromProducersTest extends TestCase
{
    protected function tearDown(): void
    {
        ScoreHistories::flush();
        parent::tearDown();
    }

    private function recorder(): RankingScoreService
    {
        return new class extends RankingScoreService {
            public array $replaced = [];
            public array $tails = [];

            public function __construct() {}

            public function loadWatermark(string $section, string $period): ?Carbon { return null; }
            public function saveWatermark(string $section, string $period, Carbon $watermark): void {}
            public function loadSnapshot(string $section, string $period): array { return []; }
            public function saveSnapshot(string $section, string $period, array $snapshot): void {}

            public function replaceBucket(string $section, string $period, array $base): int
            {
                $this->replaced[] = [$section, $period, $base];

                return count($base);
            }

            public function mergeTail(string $section, string $period, array $tail): int
            {
                $this->tails[] = [$section, $period, $tail];

                return count($tail);
            }
        };
    }

    private function games(array $scores): ScoreHistory
    {
        return new class ($scores) implements ScoreHistory {
            public array $calls = [];

            public function __construct(private array $scores) {}

            public function sections(): array { return ['games']; }

            public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array
            {
                $this->calls[] = [$to === null ? 'tail' : 'base', $fromExclusive];

                return $to === null ? [9 => 3.0] : $this->scores;
            }
        };
    }

    public function test_the_games_board_is_rebuilt_from_the_games_history_with_a_gap_tail(): void
    {
        $recorder = $this->recorder();
        $this->app->instance(RankingScoreService::class, $recorder);
        $this->app->instance(ScoreHistories::class, new ScoreHistories());
        ScoreHistories::flush();
        $history = $this->games([1 => 500.0, 2 => 300.0]);
        app(ScoreHistories::class)->register($history);

        $this->assertSame(0, Artisan::call('ranking:backfill', ['section' => 'games', 'period' => 'daily']));

        $this->assertStringContainsString('games/daily → 2 members', Artisan::output());
        $this->assertSame([['games', 'daily', [1 => 500.0, 2 => 300.0]]], $recorder->replaced);
        $this->assertSame([['games', 'daily', [9 => 3.0]]], $recorder->tails, 'the rows after the watermark are put back, as for every other board');
        $this->assertSame([['base', false], ['tail', true]], $history->calls);
    }

    public function test_a_section_nobody_produces_is_rebuilt_empty_without_an_error(): void
    {
        $recorder = $this->recorder();
        $this->app->instance(RankingScoreService::class, $recorder);
        ScoreHistories::flush();
        $this->app->instance(ScoreHistories::class, new ScoreHistories());

        $this->assertSame(0, Artisan::call('ranking:backfill', ['section' => 'games', 'period' => 'daily']));

        $this->assertStringContainsString('games/daily → 0 members', Artisan::output());
        $this->assertSame([['games', 'daily', []]], $recorder->replaced);
    }

    public function test_the_manual_games_command_rebuilds_the_live_buckets_own_window(): void
    {
        $recorder = $this->recorder();
        $this->app->instance(RankingScoreService::class, $recorder);
        $this->app->instance(GameRankingService::class, new GameRankingService($recorder));
        $this->app->instance(ScoreHistories::class, new ScoreHistories());
        ScoreHistories::flush();
        app(ScoreHistories::class)->register($this->games([4 => 40.0]));

        $this->assertSame(0, Artisan::call('game:backfill-ranking', ['--type' => 'weekly']));

        $this->assertSame([['games', 'weekly', [4 => 40.0]]], $recorder->replaced);
    }
}
