<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * Owner 2026-11-05: ten charge levels uploaded from the panel must show ten pictures, not one row "1-10" with level 10's picture.
 * Chunks of ten are for long ladders only; a panel save must be seen by the very next read.
 */
final class ShortLadderShowsEveryLevelTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2, 4, 5])->delete();
        Cache::forget('levels_chunks');
        Sanctum::actingAs(User::factory()->create());
    }

    private function tier(int $type, int $level): void
    {
        DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $level * 10, 'img' => "img/{$type}-{$level}.png"]);
    }

    public function test_ten_charge_levels_give_ten_rows_each_with_its_own_picture(): void
    {
        foreach (range(1, 10) as $l) {
            $this->tier(5, $l);
        }

        $charge = $this->getJson('api/levels/badges')->assertOk()->json('data.charge');

        $this->assertCount(10, $charge);
        foreach (range(1, 10) as $i => $l) {
            $this->assertSame(['minlevel' => $l, 'maxlevel' => $l, 'badge' => "img/5-{$l}.png"], $charge[$i]);
        }
    }

    public function test_a_long_ladder_is_still_in_chunks_of_ten_and_a_lone_last_level_is_its_own_row(): void
    {
        foreach (range(1, 41) as $l) {
            $this->tier(2, $l);
        }

        $rows = $this->getJson('api/levels/badges')->assertOk()->json('data.sender');

        $this->assertCount(5, $rows);
        $this->assertSame(['minlevel' => 1, 'maxlevel' => 10, 'badge' => 'img/2-10.png'], $rows[0]);
        $this->assertSame(['minlevel' => 41, 'maxlevel' => 41, 'badge' => 'img/2-41.png'], $rows[4]);
    }

    public function test_a_tier_saved_from_the_panel_is_in_the_very_next_answer_not_an_hour_later(): void
    {
        $this->tier(5, 1);
        $this->assertCount(1, $this->getJson('api/levels/badges')->json('data.charge'));

        LevelTier::query()->create(['type' => 5, 'level' => 2, 'exp' => 20, 'img' => 'img/5-2.png']);
        $this->assertCount(2, $this->getJson('api/levels/badges')->json('data.charge'));

        LevelTier::query()->where(['type' => 5, 'level' => 2])->first()->update(['img' => 'img/new.png']);
        $this->assertSame('img/new.png', $this->getJson('api/levels/badges')->json('data.charge.1.badge'));
    }
}
