<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Contracts\TargetLadder;
use Modules\AgencyApp\Services\Earnings\NullTargetLadder;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Modules\Targets\Services\EloquentTargetLadder;
use Modules\AgencyApp\Services\Earnings\HostTransferCarry;
use Modules\AgencyApp\Services\Earnings\RegularTarget;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;

/**
 * The agencies split, card 3: the salary engine and the reports read the ladder through the TargetLadder port (card 4 moves the ladder to
 * the Targets feature, which then answers it). Its Eloquent answers are the queries the readers made before; and the readers ask the port,
 * not the model: a ladder bound in its place is the one they see.
 */
final class TargetLadderPortTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;

    private array $levels = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '1000', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
        $generation = TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 30, 'agency_share' => 5, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
            ['diamonds' => 200000, 'usd' => 60, 'agency_share' => 9, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
            ['diamonds' => 300000, 'usd' => 90, 'agency_share' => 12, 'host_usd' => 240, 'agency_usd' => 24, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 1, 1));
        $this->levels = Target::where('generation_id', $generation->id)->orderBy('diamonds')->get()->all();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    /** card 4: the Targets feature answers the port; the old names of the ladder's classes are the moved classes */
    public function test_the_targets_feature_binds_the_ladder_read_from_its_tables(): void
    {
        $this->assertInstanceOf(EloquentTargetLadder::class, app(TargetLadder::class));
        $this->assertSame(Target::class, get_class(new \Modules\AgencyApp\Entities\Target()), 'the agencies\' old name is the moved class');
        $this->assertSame(TargetGeneration::class, get_class(new \Modules\AgencyApp\Entities\TargetGeneration()));
        $this->assertFileDoesNotExist(base_path('Modules/AgencyApp/Entities/Target.php'));
        $this->assertSame('target', \App\Admin\Support\HandleActionRegistry::deletePermissions()[Target::class] ?? null, 'a level\'s delete permission moved with it');
    }

    /** D2: without the Targets feature there is no ladder - no level, no next level, a row's level is missing */
    public function test_without_targets_the_ladder_is_empty(): void
    {
        $ladder = new NullTargetLadder();
        $row = new \Modules\AgencyApp\Entities\UserTargetEarning();
        $row->forceFill(['target_id' => $this->levels[0]->id]);

        $this->assertSame([], $ladder->levels()->all());
        $this->assertNull($ladder->level((int) $this->levels[0]->id));
        $this->assertNull($ladder->levelAbove(null));
        $this->assertNull($ladder->lastUnderUsd(1000));
        $this->assertNull($ladder->levelOf($row, 'target_id')->first());

        $this->app->instance(TargetLadder::class, $ladder);
        $this->assertNull((new RegularTarget())->getTarget(1000000), 'the engine prices no level');
    }

    public function test_the_answers_are_the_queries_the_readers_made(): void
    {
        $row = new \Modules\AgencyApp\Entities\UserTargetEarning();
        $row->forceFill(['target_id' => $this->levels[1]->id]);
        $this->assertSame((int) $this->levels[1]->id, (int) $row->target?->getKey(), 'a salary row names its level');
        $line = new \Modules\AgencyApp\Entities\AgencyWalletLog();
        $line->forceFill(['related_id' => $this->levels[2]->id]);
        $this->assertSame((int) $this->levels[2]->id, (int) $line->target?->getKey(), 'an agency wallet line names its level');

        $ladder = app(TargetLadder::class);
        $id = fn (?Model $m) => $m?->getKey();
        [$one, $two, $three] = array_map(fn ($l) => (int) $l->id, $this->levels);

        $this->assertSame([$one, $two, $three], $ladder->levels()->modelKeys(), 'ascending by diamonds');
        $this->assertSame(Target::currentLadder()->modelKeys(), $ladder->levels()->modelKeys());
        $this->assertSame([], $ladder->levels(Carbon::create(2025, 12, 31))->modelKeys(), 'before the first generation: no ladder');
        $this->assertSame($two, $id($ladder->level($two)));
        $this->assertNull($ladder->level(0));
        $this->assertSame($one, $id($ladder->levelAbove(null)), 'the lowest level');
        $this->assertSame($two, $id($ladder->levelAbove(100000)), 'strictly above');
        $this->assertSame($three, $id($ladder->levelAbove('250000')));
        $this->assertNull($ladder->levelAbove(300000));
        $this->assertSame($two, $id($ladder->lastUnderUsd('61.5')), 'the highest old percentage under the figure');
        $this->assertSame($one, $id($ladder->lastUnderUsd(60)), 'strictly under');
        $this->assertNull($ladder->lastUnderUsd(30));
    }

    /**
     * Backlog 151 (11-21): the host's next level and the agency's share in the app were read from every generation the ladder ever had
     * (TargetRepository's getByDiamonds / getByUsd, kept verbatim through the agencies split). An admin who replaced the ladder still saw
     * his hosts measured against a level of the old one. They read the ladder in force now, as the admin has set it; the port has no
     * read of every generation any more. Display only: a salary row keeps the level it was priced on (level()), the engine is unchanged.
     */
    public function test_the_next_level_a_host_sees_is_of_the_ladder_in_force(): void
    {
        TargetGeneration::startNew([
            ['diamonds' => 50000, 'usd' => 10, 'agency_share' => 1, 'host_usd' => 30, 'agency_usd' => 3, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
            ['diamonds' => 400000, 'usd' => 95, 'agency_share' => 20, 'host_usd' => 300, 'agency_usd' => 30, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 2, 1));
        $host = \App\Models\User::factory()->create();
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'month' => 10, 'year' => 2026, 'user_agency_id' => 1, 'hours' => '0/0', 'days' => '0/0',
            'earning_usd' => 0, 'cut_amount' => 0, 'diamond' => '250000 / 300000', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $out = \App\Support\UserPayload::value(null, 'host_earnings', $host, null, ['month' => 10, 'year' => 2026]);

        $this->assertSame('250000 / 400000', $out['diamond'] ?? null, 'the next level of the ladder in force, not the older 300,000');

        // the agency's share on the target screen: 92 dollars of his other months stand under the newer 10 (1%), not the older 90 (12%)
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'month' => 9, 'year' => 2026, 'user_agency_id' => 1, 'hours' => '0/0', 'days' => '0/0',
            'earning_usd' => 92, 'cut_amount' => 0, 'diamond' => '0 / 0', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $screen = app(\Modules\AgencyApp\Services\Domain\AgencyService::class)->agencyTarget(0, $host, 2026, 10);
        $this->assertEquals(92, $screen['data']['target']);
        $this->assertEqualsWithDelta(0.92, (float) $screen['data']['rate_percentage'], 0.0001, 'the newer 1% of 92, not the older 12% (11.04)');
        $ladder = app(TargetLadder::class);
        $this->assertFalse(method_exists($ladder, 'levelAboveInAnyGeneration'), 'no read of every generation is left on the port');
        $this->assertFalse(method_exists($ladder, 'lastUnderUsdInAnyGeneration'));
    }

    /** a ladder bound in the port's place is the one the engine, the list of levels, the next level and the carry see */
    public function test_the_readers_ask_the_port(): void
    {
        $fake = new Target();
        $fake->forceFill(['id' => 987654, 'level' => 1, 'diamonds' => 5, 'hours' => 0, 'days' => 0, 'host_usd' => '1.2300', 'agency_usd' => '0.1000', 'bd_usd' => '0.0000', 'usd' => 1, 'agency_share' => 2]);
        $this->app->instance(TargetLadder::class, new class($fake) implements TargetLadder {
            public function __construct(private Model $only)
            {
            }

            public function levels(?CarbonInterface $at = null): Collection
            {
                return new Collection([$this->only]);
            }

            public function level(int $id): ?Model
            {
                return $id === 987654 ? $this->only : null;
            }

            public function levelAbove(int|float|string|null $diamonds): ?Model
            {
                return $diamonds === null || (float) $diamonds < 5 ? $this->only : null;
            }

            public function lastUnderUsd(int|float|string|null $usd): ?Model
            {
                return (float) $usd > 1 ? $this->only : null;
            }

            public function levelOf(Model $owner, string $foreignKey): BelongsTo
            {
                return $owner->belongsTo(get_class($owner), $foreignKey)->whereRaw('1 = 0');
            }
        });

        $this->assertSame(987654, (int) (new RegularTarget())->getTarget(10)?->getKey(), 'the engine prices on the port\'s ladder');
        $this->assertNull((new RegularTarget())->getTarget(4));

        $levels = app(\Modules\AgencyApp\Services\Domain\AgencyService::class)->allTargets($this->buildHostWithTargetsWorld(974393)['host']);
        $this->assertSame([[1, 5.0, 1.23]], $levels->map(fn ($l) => [$l['level'], $l['diamonds'], $l['dollar_value']])->all(), 'the list of levels is the port\'s');

        $this->assertSame(5, app(\Modules\AgencyApp\Services\EloquentAgencyDirectory::class)->nextLadderDiamonds(0), 'the next level of the directory');

        // card 4: the level a salary row or an agency wallet line names is the port's relation (the bound ladder knows no level here)
        $row = new \Modules\AgencyApp\Entities\UserTargetEarning();
        $row->forceFill(['target_id' => $this->levels[0]->id]);
        $this->assertNull($row->target, 'a salary row\'s level');
        $line = new \Modules\AgencyApp\Entities\AgencyWalletLog();
        $line->forceFill(['related_id' => $this->levels[0]->id]);
        $this->assertNull($line->target, 'an agency wallet line\'s level');
        $this->assertNull(app(\Modules\AgencyApp\Services\EloquentAgencyDirectory::class)->nextLadderDiamonds(5));
    }
}
