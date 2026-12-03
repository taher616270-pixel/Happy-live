<?php

namespace Modules\Levels\Tests\Feature;

use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Levels\Support\NextLevel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * U3 (wave 6): MyDataResource's `next_receiver_level` used to read the levels feature's model and walk the ladder itself
 * (Common::getNextLevelDataFromCache). It asks NextLevel::of() now, which asks the LevelTierCatalog port. The answer has to be the
 * one the old walk gave for EVERY level of a ladder, including the two edges: a level at or past the top answers the top level, and a
 * ladder this install does not have answers 0.
 */
class NextLevelTest extends TestCase
{
    use DatabaseTransactions;

    /** the old walk, verbatim in behaviour: first row above the level, else the last row, else 0 */
    private function oldWalk(array $ladder, int $level): int
    {
        if ($ladder === []) {
            return 0;
        }
        foreach ($ladder as $row) {
            if ($row->level > $level) {
                return $row->level;
            }
        }

        return (int) (end($ladder)->level ?? 0);
    }

    /** @param array<int, list<LevelTierData>> $byType */
    private function catalog(array $byType): LevelTierCatalog
    {
        return new class($byType) implements LevelTierCatalog {
            public function __construct(private array $byType)
            {
            }

            public function byType(int $type): array
            {
                return $this->byType[$type] ?? [];
            }

            public function find(int $type, int $level): ?LevelTierData
            {
                foreach ($this->byType($type) as $row) {
                    if ($row->level === $level) {
                        return $row;
                    }
                }

                return null;
            }

            public function nextAfter(int $type, int $level): ?LevelTierData
            {
                foreach ($this->byType($type) as $row) {
                    if ($row->level > $level) {
                        return $row;
                    }
                }

                return null;
            }

            public function levelForExp(int $type, int|float $exp): ?LevelTierData
            {
                $hit = null;
                foreach ($this->byType($type) as $row) {
                    if ($row->exp <= $exp) {
                        $hit = $row;
                    }
                }

                return $hit;
            }
        };
    }

    private function ladder(array $levels, int $type = 1): array
    {
        $id = 1;

        return array_map(fn (int $l) => new LevelTierData($id++, $type, $l, $l * 100), $levels);
    }

    public function test_every_level_of_a_ladder_gets_what_the_old_walk_gave(): void
    {
        $ladder = $this->ladder([1, 2, 3, 5, 8, 13]);
        $this->app->instance(LevelTierCatalog::class, $this->catalog([1 => $ladder]));

        foreach (range(-1, 16) as $level) {
            $this->assertSame($this->oldWalk($ladder, $level), NextLevel::of(1, $level), "level {$level}");
        }
    }

    public function test_at_the_top_the_answer_is_the_top_level_itself(): void
    {
        $this->app->instance(LevelTierCatalog::class, $this->catalog([1 => $this->ladder([1, 2, 3])]));

        $this->assertSame(3, NextLevel::of(1, 3));
        $this->assertSame(3, NextLevel::of(1, 99));
    }

    public function test_a_ladder_this_install_does_not_have_answers_zero(): void
    {
        $this->app->instance(LevelTierCatalog::class, $this->catalog([1 => $this->ladder([1, 2, 3])]));

        $this->assertSame(0, NextLevel::of(9, 2));
    }

    public function test_the_ladders_do_not_mix(): void
    {
        $this->app->instance(LevelTierCatalog::class, $this->catalog([
            1 => $this->ladder([1, 2, 3], 1),
            2 => $this->ladder([10, 20], 2),
        ]));

        $this->assertSame(2, NextLevel::of(1, 1));
        $this->assertSame(20, NextLevel::of(2, 10));
    }

    public function test_a_base_without_the_levels_feature_answers_zero(): void
    {
        $this->app->bind(LevelTierCatalog::class, \Modules\Levels\Services\NullLevelTierCatalog::class);

        $this->assertSame(0, NextLevel::of(1, 5));
    }

    public function test_the_real_catalog_over_level_tiers_rows_gives_what_the_old_walk_over_the_model_gave(): void
    {
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        // inserted in REVERSE order and the two ladders interleaved: the answer must come from the level order, not the insert order
        foreach ([[1, 5], [2, 20], [1, 3], [2, 10], [1, 1], [1, 2], [2, 30]] as [$type, $level]) {
            DB::table('level_tiers')->insert([
                'type' => $type, 'level' => $level, 'exp' => $level * 1000, 'img' => "levels/{$type}-{$level}.png",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::flush();

        $grouped = LevelTier::collectionBuilder()->orderBy('level')->get()->groupBy('type');
        foreach ([1, 2] as $type) {
            foreach (range(0, 35) as $level) {
                $old = (int) \Modules\Levels\Support\LevelCenter::getNextLevelDataFromCache($type, $level, $grouped)['next_level'];
                $this->assertSame($old, NextLevel::of($type, $level), "type {$type} level {$level}");
            }
        }
        $this->assertSame(0, NextLevel::of(3, 1), 'a type with no rows');
    }
}
