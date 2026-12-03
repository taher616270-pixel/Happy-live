<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Models\User;
use Modules\Ranking\Ports\RankingFeed;
use Modules\Ranking\Ports\ScoreVisibility;
use Illuminate\Support\Facades\Cache;
use Modules\Ranking\Services\GameRankingService;
use Modules\Ranking\Services\RankingScoreService;
use Modules\Ranking\Services\RankingVisibility;
use Modules\Ranking\Support\ScoreFeed;
use Tests\TestCase;

/**
 * The two doors between the base and the ranking feature. The base tells "a gift was booked / a game was won" through
 * RankingFeed and asks "may this viewer see this score" through ScoreVisibility; it never names a class of the module.
 *
 * With the feature on the doors reach the module's services; with it off (the Null bindings the base plants) a gift or a
 * game win scores nothing and no viewer sees any score.
 */
final class RankingPortsTest extends TestCase
{
    public function test_with_the_feature_on_the_feed_reaches_the_score_service_and_the_games_board(): void
    {
        $seen = [];
        $scores = new class ($seen) extends RankingScoreService {
            public function __construct(public array &$seen)
            {
            }

            public function add(string $section, int|string $member, $points): void
            {
                $this->seen[] = ['add', $section, $member, $points];
            }

            public function addBatch(array $bySection): void
            {
                $this->seen[] = ['batch', $bySection];
            }
        };
        $this->app->instance(RankingScoreService::class, $scores);
        $this->app->instance(GameRankingService::class, new GameRankingService($scores));

        $feed = app(RankingFeed::class);
        $this->assertInstanceOf(ScoreFeed::class, $feed);

        $feed->add('lucky', 7, 100);
        $feed->addBatch(['wealth' => [7 => 5.0]]);
        $feed->gamePlayed(9, 40);

        $this->assertSame([
            ['add', 'lucky', 7, 100],
            ['batch', ['wealth' => [7 => 5.0]]],
            ['add', 'games', 9, 40],
        ], $seen);
    }

    public function test_without_the_feature_the_feed_scores_nothing(): void
    {
        \App\Support\FeatureCalls::flush();
        $touched = false;
        $this->app->instance(RankingScoreService::class, new class ($touched) extends RankingScoreService {
            public function __construct(private bool &$touched)
            {
            }

            public function add(string $section, int|string $member, $points): void
            {
                $this->touched = true;
            }

            public function addBatch(array $bySection): void
            {
                $this->touched = true;
            }
        });

        // the producers (gifts, lucky gifts, games) ask by name with their own default: nobody registered the name, so they get it back
        $this->assertSame('default', \App\Support\FeatureCalls::call('ranking_feed.add', 'default', 'wealth', 1, 10));
        $this->assertSame('default', \App\Support\FeatureCalls::call('ranking_feed.add_batch', 'default', ['charm' => [1 => 10.0]]));
        $this->assertSame('default', \App\Support\FeatureCalls::call('ranking_feed.game_played', 'default', 1, 10));

        $this->assertFalse($touched, 'with the feature absent the producers never reach a score service');
    }

    public function test_score_visibility_is_the_rankings_per_viewer_answer_and_closed_without_it(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($viewer);

        $real = app(ScoreVisibility::class);
        $this->assertInstanceOf(RankingVisibility::class, $real);
        $this->assertTrue($real->isSelf($viewer->id));
        $this->assertFalse($real->isSelf($other->id));
        $this->assertTrue($real->maySeeScoreOf($viewer->id));
        $this->assertFalse($real->maySeeScoreOf($other->id));

        \App\Support\FeatureCalls::flush();
        $this->assertFalse(\App\Support\FeatureCalls::call('score_visibility.may_see_agency_score', false, 1), 'no ranking installed: nobody sees an agency score');
    }

    public function test_the_base_never_names_a_class_of_the_ranking_module(): void
    {
        $offenders = [];
        foreach (['app', 'routes', 'config', 'database/seeders', 'bootstrap'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $src = (string) file_get_contents($f->getPathname());
                if (preg_match('/Modules.{1,2}Ranking(?!Reward)/', $src)) {
                    $offenders[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $f->getPathname());
                }
            }
        }

        $this->assertSame([], $offenders, 'the base tells the ranking through Modules\Ranking\Ports\RankingFeed / ScoreVisibility, never by name');
    }
}
