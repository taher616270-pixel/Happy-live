<?php

namespace Modules\Vip\Tests\Feature\Api;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The colours of a VIP level's screens belong to the level (o_vips), edited in the panel, sent with /vips/list.
 * The migration fills only the levels that have none, with the values the app used to carry.
 */
class VipLevelColorsTest extends RegressionTestCase
{
    private const KEYS = ['bg_color', 'gold_color', 'gold_light_color'];

    private function level(array $colors = []): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-COLORS', 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 10, 'expire' => 30,
            'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
        ] + $colors);
    }

    private function runMigration(): void
    {
        (require dirname(__DIR__, 3) . '/Database/Migrations/2026_10_30_100000_add_level_colors_to_o_vips.php')->up();
    }

    public function test_the_list_carries_the_level_colours_and_empty_strings_when_a_level_has_none(): void
    {
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser());
        $painted = $this->level(['bg_color' => '#112233', 'gold_color' => '#778899', 'gold_light_color' => '#AABBCC']);
        $plain = $this->level();

        $rows = collect($this->getJson('/api/vips/list')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['#112233', '#778899', '#AABBCC'], array_map(fn ($k) => $rows[$painted][$k], self::KEYS));
        $this->assertSame(['', '', ''], array_map(fn ($k) => $rows[$plain][$k], self::KEYS));
    }

    public function test_the_migration_fills_only_what_is_empty(): void
    {
        $kept = $this->level(['bg_color' => '#123456']);
        $empty = $this->level();

        $this->runMigration();

        $this->assertSame('#123456', DB::table('o_vips')->where('id', $kept)->value('bg_color'), 'a colour the panel set stays');
        $this->assertNotNull(DB::table('o_vips')->where('id', $kept)->value('gold_color'), 'its other empty colours are filled');
        $row = DB::table('o_vips')->where('id', $empty)->first();
        foreach (self::KEYS as $key) {
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', (string) $row->$key, $key);
        }
        $this->assertSame('#FDD54C', $row->gold_color);
    }
}
