<?php

namespace Modules\Levels\Tests\Feature\Ports;

use App\Helpers\Common;
use Modules\Ranking\Support\RankingHelper;
use App\Models\User;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Services\RankingService;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardGranter;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\Counters\UnreadCounters;
use Modules\Ranking\Ports\RankingSource;
use Modules\Ranking\Ports\RankingSources;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\RewardLevelInterval;
use Modules\Levels\Entities\WinnerLevelInterval;
use App\Services\UserCounterServices;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Tests\TestCase;

/**
 * K1 ports: the exp-level calculator, the unread-counter registry, the ranking sections, the reward pickers, the level rewards given
 * through the reward port. Each consumer runs against a fake
 * of its port: what it asks, and what it does with the answer, is what the owning feature has to honour.
 */
class K1PortsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Ranking');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    protected function tearDown(): void
    {
        // the registries are static: leave them empty for the next test's boot, which fills them again from the providers
        UnreadCounters::flush();
        RankingSources::flush();
        RewardPickers::flush();
        parent::tearDown();
    }

    private function user(array $o = []): User
    {
        return User::factory()->create($o);
    }

    // -------------------------------------------------------------- UnreadCounters

    public function test_an_unregistered_counter_counts_zero_and_a_registered_one_is_asked(): void
    {
        UnreadCounters::flush();
        $counters = new UnreadCounters();
        $user = $this->user();

        $this->assertFalse($counters->has('mall'));
        $this->assertSame(0, $counters->count('mall', $user, '2020-01-01'));

        $seen = [];
        $counters->register('mall', function ($u, $since) use (&$seen) {
            $seen[] = [$u->id, $since];

            return 7;
        });

        $this->assertTrue($counters->has('mall'));
        $this->assertSame(7, $counters->count('mall', $user, '2020-01-01'));
        $this->assertSame([[$user->id, '2020-01-01']], $seen);
    }

    public function test_the_stores_badges_come_from_the_registry_and_are_zero_without_it(): void
    {
        $user = $this->user();
        UnreadCounters::flush();
        $registry = new UnreadCounters();
        $registry->register('mybag', fn ($u, $since) => 3);
        $this->app->instance(UnreadCounters::class, $registry);
        $service = new UserCounterServices();

        $this->assertSame(3, $service->getCountByType($user, 'mybag', '2020-01-01'));
        $this->assertSame(0, $service->getCountByType($user, 'mall', '2020-01-01'), 'a type nobody registered counts 0');
    }

    // ---------------------------------------------------------------- RankingSources

    private function source(string $section, string $tag): RankingSource
    {
        return new class ($section, $tag) implements RankingSource {
            public function __construct(private string $section, private string $tag)
            {
            }

            public function section(): string
            {
                return $this->section;
            }

            public function hydrate(array $topN): LengthAwarePaginator
            {
                return new LengthAwarePaginator(collect([$this->tag, count($topN)]), 2, 10);
            }

            public function present(mixed $rows): mixed
            {
                return ['presented' => $this->tag, 'rows' => $rows];
            }
        };
    }

    public function test_a_section_nobody_serves_is_an_empty_board_and_shows_as_it_is(): void
    {
        RankingSources::flush();
        $sources = new RankingSources();

        $board = $sources->hydrate('agency', [['member' => '1', 'score' => 5.0]]);

        $this->assertInstanceOf(LengthAwarePaginator::class, $board);
        $this->assertSame(0, $board->total());
        $this->assertSame('rows', $sources->present('agency', 'rows'));
    }

    public function test_a_registered_section_hydrates_and_shows_through_its_source(): void
    {
        RankingSources::flush();
        $sources = new RankingSources();
        $sources->register($this->source('agency', 'A'));
        $this->app->instance(RankingSources::class, $sources);

        $board = app(RankingRepository::class)->hydrateAgencyRanking([['member' => '1', 'score' => 5.0]]);
        $this->assertSame(['A', 1], $board->items());
        $this->assertSame(['presented' => 'A', 'rows' => 'x'], RankingHelper::transformData(5, 'x'));
        $this->assertSame('x', RankingHelper::transformData(1, 'x'), 'only the agency board is shaped by a source');
    }

    public function test_two_different_sources_cannot_serve_one_section(): void
    {
        RankingSources::flush();
        $sources = new RankingSources();
        $sources->register($this->source('agency', 'A'));
        $sources->register($this->source('agency', 'A')); // the same class again is fine

        $other = new class implements RankingSource {
            public function section(): string
            {
                return 'agency';
            }

            public function hydrate(array $topN): LengthAwarePaginator
            {
                return new LengthAwarePaginator([], 0, 10);
            }

            public function present(mixed $rows): mixed
            {
                return $rows;
            }
        };

        $this->expectException(\LogicException::class);
        $sources->register($other);
    }

    // ----------------------------------------------------------------- RewardPickers

    public function test_a_reward_type_is_offered_only_when_a_feature_registered_its_picker(): void
    {
        RewardPickers::flush();
        $pickers = new RewardPickers();
        $this->assertNull($pickers->for('ware'));
        $this->assertSame([], $pickers->all());

        $pickers->register('ware', 'wares', 'Modules\\Mall\\Admin\\Selectables\\Wares', 'target1');

        $this->assertSame(['label' => 'wares', 'selectable' => 'Modules\\Mall\\Admin\\Selectables\\Wares', 'field' => 'target1'], $pickers->for('ware'));
        $this->assertSame(['ware'], array_keys($pickers->all()));
    }

    public function test_the_level_reward_does_not_name_the_features_it_points_at(): void
    {
        foreach (['ware', 'vip', 'badge', 'customAchievement'] as $relation) {
            $this->assertFalse(method_exists(RewardLevelInterval::class, $relation), "{$relation} is the owning feature's relation, registered from its provider");
        }
        RewardLevelInterval::resolveRelationUsing('k1_probe', fn ($m) => $m->hasOne(User::class, 'id', 'target'));
        $this->assertTrue(RewardLevelInterval::hasTargetRelation('k1_probe'));
        $this->assertFalse(RewardLevelInterval::hasTargetRelation('k1_missing.images'));
    }

    public function test_the_history_screen_loads_only_the_target_relations_that_exist(): void
    {
        RewardLevelInterval::resolveRelationUsing('k1_probe', fn ($m) => $m->hasOne(User::class, 'id', 'target'));
        $controller = new \Modules\Levels\Admin\Controllers\RewardLevelHistoryController();
        $method = new \ReflectionMethod($controller, 'rewardRelations');
        $method->setAccessible(true);

        $this->assertSame(
            ['rewardLevelInterval.k1_probe', 'rewardLevelInterval.k1_probe.images'],
            $method->invoke($controller, 'rewardLevelInterval.', ['k1_probe', 'k1_missing', 'k1_probe.images', 'k1_missing.images'])
        );
    }

    // ------------------------------------------------------- level rewards via the port

    /** @return array{0: object, 1: GrantOutcome[]} a granter per type that records what it was asked and answers `$outcomes[type]` */
    private function granters(array $outcomes): object
    {
        $recorder = new class {
            /** @var list<array{string, int, int|string, ?int, string}> */
            public array $calls = [];
        };
        \Modules\Levels\Tests\Support\LevelRewardKinds::bind($this->app, function (string $type, int $userId, int|string $target, ?int $days, string $origin) use ($outcomes, $recorder) {
            $recorder->calls[] = [$type, $userId, $target, $days, $origin];

            return $outcomes[$type];
        }, ...array_keys($outcomes));

        return $recorder;
    }

    private function interval(int $type): int
    {
        $id = DB::table('level_intervals')->insertGetId(['name' => 'k1', 'min' => 1, 'max' => 100, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->insert([
            ['level_interval_id' => $id, 'type' => 'vip', 'target' => 501, 'expire' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['level_interval_id' => $id, 'type' => 'ware', 'target' => 502, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $id;
    }

    private function runJob(object $job): void
    {
        try {
            $job->handle();
        } catch (\Throwable $e) {
            // the notification at the very end of RewardWinnerLevel is not what is measured; the rewards are written before it
        }
    }

    public function test_the_level_reward_job_gives_vip_and_ware_through_the_port_and_records_both(): void
    {
        $user = $this->user();
        $id = $this->interval(9201);
        $calls = $this->granters(['vip' => GrantOutcome::granted(), 'ware' => GrantOutcome::granted()]);

        $this->runJob(new RewardWinnerLevel($user->id, 5, 9201));

        $this->assertSame([
            ['vip', $user->id, 501, 10, 'reward-winner-level'],
            ['ware', $user->id, 502, null, 'reward-winner-level'],
        ], $calls->calls);
        $this->assertSame(['vip', 'ware'], WinnerLevelInterval::where('user_id', $user->id)->where('level_interval_id', $id)->orderBy('id')->pluck('type')->all());
    }

    public function test_the_level_reward_port_gives_vip_and_ware_and_nothing_else(): void
    {
        $this->assertSame(['coins', 'vip', 'ware'], \Modules\Levels\Services\LevelRewardGrant::TYPES);
        foreach (['badge', 'achievement', 'anything'] as $type) {
            $this->assertFalse(\Modules\Levels\Services\LevelRewardGrant::handles($type), $type);
        }

        $user = $this->user();
        $id = DB::table('level_intervals')->insertGetId(['name' => 'k1', 'min' => 1, 'max' => 100, 'type' => 9205, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $id, 'type' => 'badge', 'target' => 77, 'expire' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $calls = $this->granters(['badge' => GrantOutcome::granted()]);

        $this->runJob(new RewardWinnerLevel($user->id, 5, 9205));
        (new RewardWinnerLevelInterval($user->id, 5, 9205))->handle();

        $this->assertSame([], $calls->calls, 'a badge is not a level reward of the port');
        $this->assertSame(0, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_the_level_reward_job_stops_at_a_reward_whose_target_is_gone(): void
    {
        $user = $this->user();
        $this->interval(9202);
        $calls = $this->granters(['vip' => GrantOutcome::skipped(SkipReason::TargetMissing), 'ware' => GrantOutcome::granted()]);

        $this->runJob(new RewardWinnerLevel($user->id, 5, 9202));

        $this->assertCount(1, $calls->calls, 'the rest of the rewards are not given');
        $this->assertSame(0, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_a_level_reward_of_a_type_nobody_serves_is_neither_given_nor_recorded(): void
    {
        $user = $this->user();
        $this->interval(9203);
        $this->granters([]);

        $this->runJob(new RewardWinnerLevel($user->id, 5, 9203));
        (new RewardWinnerLevelInterval($user->id, 5, 9203))->handle();

        $this->assertSame(0, WinnerLevelInterval::where('user_id', $user->id)->count());
    }

    public function test_the_interval_job_records_a_reward_whose_target_is_gone_as_it_always_did(): void
    {
        $user = $this->user();
        $this->interval(9204);
        $calls = $this->granters(['vip' => GrantOutcome::skipped(SkipReason::TargetMissing), 'ware' => GrantOutcome::granted()]);

        (new RewardWinnerLevelInterval($user->id, 5, 9204))->handle();

        $this->assertSame([
            ['vip', $user->id, 501, 10, 'reward-winner-interval'],
            ['ware', $user->id, 502, null, 'reward-winner-interval'],
        ], $calls->calls);
        $this->assertSame(['vip', 'ware'], WinnerLevelInterval::where('user_id', $user->id)->orderBy('id')->pluck('type')->all());
    }
}
