<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Modules\Ranking\Ports\ScoreHistories;
use Modules\Ranking\Ports\ScoreHistory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Services\RankingScoreService;
use Modules\Ranking\Services\RankingVisibility;
use Tests\TestCase;

/**
 * The ranking feature stands on its own (owner's decision 2026-10-21: a feature names no other feature, its code, its tables or its
 * relations; whatever it needs from one goes through a port that has a Null).
 *
 *  - a static guard on the source of Modules/Ranking and Modules/RankingReward: no class of another module, no read of another feature's table;
 *  - the producers of the points (gifts, the lucky box, the games) tell the ranking their history through the ScoreHistory port: with none
 *    of them the boards are empty and nothing fails; with several they are summed member by member; the window reaches them in the zone
 *    their rows are stored in;
 *  - who may see an agency's scores is asked of the agencies feature through AgencyDirectory: without it nobody is a manager.
 */
final class RankingStandsAloneTest extends TestCase
{
    /** @return list<string> */
    private function sources(): array
    {
        $out = [];
        foreach (['Ranking', 'RankingReward'] as $module) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("Modules/{$module}"), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->getExtension() === 'php' && ! str_contains(str_replace('\\', '/', $f->getPathname()), '/Tests/')) {
                    $out[] = str_replace('\\', '/', $f->getPathname());
                }
            }
        }

        return $out;
    }

    /**
     * The modules a source of $module may name: the pair (the ranking and its add-on) and the features its feature.json REQUIRES
     * (`rewards@^1.1` is a declared link, and the contract checks it). A feature it only lists as optional is reached through a port or a
     * feature call and is never named.
     *
     * @return list<string>
     */
    private function mayName(string $module): array
    {
        $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
        $needed = [];
        foreach ((array) ($manifest['requires'] ?? []) as $need) {
            $slug = explode('@', (string) $need)[0];
            if (! str_contains($slug, ':')) {
                $needed[] = $slug;
            }
        }

        $may = ['Ranking', 'RankingReward'];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $other = json_decode((string) file_get_contents($file), true);
            if (in_array($other['slug'] ?? null, $needed, true)) {
                $may[] = basename(dirname($file));
            }
        }

        return array_values(array_unique($may));
    }

    /**
     * The `Modules\X\` a source names for every X that is not in $may.
     *
     * @param list<string> $may
     * @return list<string>
     */
    private function foreignModules(string $code, array $may): array
    {
        preg_match_all('/Modules\\\\([A-Za-z]+)\\\\/', $code, $hits, PREG_SET_ORDER);

        return array_values(array_unique(array_map(
            fn (array $hit): string => $hit[0],
            array_filter($hits, fn (array $hit): bool => ! in_array($hit[1], $may, true))
        )));
    }

    public function test_no_file_of_the_ranking_names_a_class_of_another_module(): void
    {
        $files = $this->sources();
        $this->assertNotEmpty($files);

        $root = str_replace('\\', '/', base_path('Modules')) . '/';
        $may = [];
        $offenders = [];
        foreach ($files as $file) {
            $module = explode('/', substr($file, strlen($root)))[0];
            $may[$module] ??= $this->mayName($module);
            $foreign = $this->foreignModules((string) file_get_contents($file), $may[$module]);
            if ($foreign !== []) {
                $offenders[basename($file)] = $foreign;
            }
        }

        $this->assertSame([], $offenders, 'a source names a module that its feature.json does not require');
    }

    public function test_the_guard_sees_a_module_nobody_required_and_lets_a_required_one_through(): void
    {
        $rewards = 'app(\Modules\Rewards\Support\Rewards::class)';
        $gifts = 'use Modules\Gifts\Models\Gift;';

        $this->assertSame(['Modules\Gifts\\'], $this->foreignModules($gifts, $this->mayName('RankingReward')), 'a module the add-on never required is seen');
        $this->assertSame(['Modules\Gifts\\'], $this->foreignModules($gifts, $this->mayName('Ranking')));
        $this->assertSame(['Modules\Rewards\\'], $this->foreignModules($rewards, $this->mayName('Ranking')), 'the ranking requires no rewards, its add-on does');
        $this->assertSame([], $this->foreignModules($rewards, $this->mayName('RankingReward')), 'rewards is in the add-on\'s feature.json requires');
        $this->assertSame([], $this->foreignModules('use Modules\Ranking\Services\RankingScoreService; use Modules\RankingReward\Support\PrizeTypes;', $this->mayName('Ranking')), 'the pair names each other');
    }

    public function test_the_ranking_reads_no_table_of_another_feature(): void
    {
        $others = 'gift_logs|gifts|fair_luck_transactions|coin_game_users\w*|agencies|agency_user_jobs|wares|users_vips|ovips|gift_rankings';

        foreach ($this->sources() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                "/(?:table|from|join)\\(\\s*['\"](?:{$others})['\"]/i",
                (string) file_get_contents($file),
                basename($file) . ' reads a table that belongs to another feature'
            );
        }
    }

    public function test_the_dead_gift_rankings_model_and_the_old_resources_are_gone(): void
    {
        foreach ([
            'Modules/Ranking/Entities/GiftRanking.php',
            'Modules/Ranking/Http/Resources/RankingUserResource.php',
            'Modules/Ranking/Http/Resources/GameRankingResource.php',
            'Modules/Ranking/Http/Resources/NewAgencyRankingResource.php',
        ] as $gone) {
            $this->assertFileDoesNotExist(base_path($gone), $gone);
        }
    }

    private function noProducers(): void
    {
        ScoreHistories::flush();
        // an instance is returned as is: the after-resolving callbacks of the producers do not run, so none of them registers again
        $this->app->instance(ScoreHistories::class, new ScoreHistories());
    }

    protected function tearDown(): void
    {
        // the registry is static: leave it empty, the next resolution lets every producer register itself again
        ScoreHistories::flush();
        FeatureCalls::flush();
        parent::tearDown();
    }

    public function test_with_no_producer_every_source_is_an_empty_board_and_nothing_fails(): void
    {
        $this->noProducers();
        $repo = app(RankingRepository::class);
        $from = Carbon::now()->startOfDay();

        foreach (RankingScoreService::SECTIONS as $section) {
            $this->assertSame([], $repo->sectionScores($section, $from, Carbon::now()), $section);
            $this->assertSame([], $repo->sectionScores($section, $from, null, true), $section);
            $this->assertSame([], $repo->fallbackTopN($section, 'daily', 10), $section);
        }
        foreach (['wealth', 'charm', 'games'] as $section) {
            $this->assertSame([], $repo->rewardBoard($section, $from, Carbon::now()), $section);
        }
        $this->assertFalse(app(ScoreHistories::class)->serves('wealth'));
    }

    private function stub(array $sections, array $scores, string $class = StubHistory::class): ScoreHistory
    {
        return new $class($sections, $scores);
    }

    public function test_several_producers_of_a_section_are_summed_member_by_member_and_others_are_not_asked(): void
    {
        $this->noProducers();
        $gifts = $this->stub(['wealth', 'charm'], ['wealth' => [1 => 300.0, 2 => 50.0], 'charm' => [9 => 7.0]]);
        $lucky = $this->stub(['wealth', 'lucky'], ['wealth' => [1 => 200.0, 3 => 10.0], 'lucky' => [1 => 200.0]], OtherStubHistory::class);
        $histories = app(ScoreHistories::class);
        $histories->register($gifts);
        $histories->register($lucky);

        $this->assertEquals([1 => 500.0, 2 => 50.0, 3 => 10.0], $histories->scores('wealth', Carbon::now()->subDay(), null));
        $this->assertEquals([9 => 7.0], $histories->scores('charm', Carbon::now()->subDay(), null));
        $this->assertEquals([1 => 200.0], $histories->scores('lucky', Carbon::now()->subDay(), null));
        $this->assertSame([], $histories->scores('games', Carbon::now()->subDay(), null));
        $this->assertCount(2, $gifts->calls, 'gifts is asked for wealth and charm only');
        $this->assertCount(2, $lucky->calls, 'the lucky box is asked for wealth and lucky only');
        $this->assertTrue($histories->serves('lucky'));
        $this->assertFalse($histories->serves('games'));
    }

    public function test_the_window_reaches_the_producers_in_the_storage_timezone_with_its_open_ends(): void
    {
        $this->noProducers();
        config(['app.timezone' => 'UTC']);
        $spy = $this->stub(['charm'], []);
        app(ScoreHistories::class)->register($spy);

        $from = Carbon::parse('2026-10-21 13:00:00', 'Asia/Riyadh');
        $to = Carbon::parse('2026-10-21 13:59:59', 'Asia/Riyadh');
        $repo = app(RankingRepository::class);

        $repo->sectionScores('charm', $from, $to);
        $repo->sectionScores('charm', $from, null, true);

        $this->assertSame(['charm', '2026-10-21 10:00:00', '2026-10-21 10:59:59', false], $spy->calls[0]);
        $this->assertSame(['charm', '2026-10-21 10:00:00', null, true], $spy->calls[1], 'a tail has no upper bound and starts strictly after the watermark');
    }

    public function test_a_producer_registered_twice_is_one_producer(): void
    {
        $this->noProducers();
        $one = $this->stub(['charm'], ['charm' => [1 => 5.0]]);
        $histories = app(ScoreHistories::class);
        $histories->register($one);
        $histories->register($one);

        $this->assertEquals([1 => 5.0], $histories->scores('charm', Carbon::now()->subDay(), null));
    }

    public function test_the_agencies_a_viewer_manages_come_from_the_agencies_feature_and_none_without_it(): void
    {
        Cache::flush();
        $viewer = User::factory()->create();

        FeatureCalls::flush();
        $this->assertFalse(RankingVisibility::forViewer($viewer)->maySeeAgencyScore(5), 'no agencies feature: nobody manages an agency');

        Cache::flush();
        // The answering owner is a stand-in, not the agencies feature: a name that is no feature is always on, so this test does not depend on
        // the agencies being installed in the database it runs on (a legacy switch of a module that is not installed is closed).
        FeatureCalls::register('agency.managed_ids', 'ranking_test', fn (int $userId): array => [5, '6', 5]);

        $visibility = RankingVisibility::forViewer($viewer);
        $this->assertTrue($visibility->maySeeAgencyScore(5));
        $this->assertTrue($visibility->maySeeAgencyScore('6'));
        $this->assertFalse($visibility->maySeeAgencyScore(7));
        $this->assertFalse($visibility->maySeeAgencyScore(0));
    }
}

/** a producer of points that records the windows it is asked for (the registry keys a producer by its class, as a provider booting twice must not double it) */
class StubHistory implements ScoreHistory
{
    public array $calls = [];

    public function __construct(private array $sections, private array $scores) {}

    public function sections(): array
    {
        return $this->sections;
    }

    public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array
    {
        $this->calls[] = [$section, $from->format('Y-m-d H:i:s'), $to?->format('Y-m-d H:i:s'), $fromExclusive];

        return $this->scores[$section] ?? [];
    }
}

/** a second producer */
final class OtherStubHistory extends StubHistory
{
}
