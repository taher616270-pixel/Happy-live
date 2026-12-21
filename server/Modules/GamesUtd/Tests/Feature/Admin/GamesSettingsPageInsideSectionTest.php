<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The settings page sits inside the Games section, last, as the feature's own menu row. */
final class GamesSettingsPageInsideSectionTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = 'games-access-settings';

    private function repair(): void
    {
        $file = base_path('Modules/GamesUtd/Database/Migrations/2026_11_08_100000_put_the_games_settings_page_inside_the_games_section.php');
        (require $file)->up();
    }

    private function cleanGamesRows(): void
    {
        DB::table('admin_menu')->whereIn('uri', ['all-games', 'coin-game-users-reports', self::URI])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Games')->whereNull('uri')->delete();
        DB::table('feature_panel_rows')->where('feature_slug', 'games')->where('kind', 'menu')->delete();
    }

    private function stray(): int
    {
        return (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => 0, 'order' => 1, 'title' => 'Games Settings', 'icon' => 'fa-gamepad', 'uri' => self::URI,
            'permission' => 'browse-games', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_stray_settings_page_moves_into_a_new_games_section_and_is_recorded(): void
    {
        $this->cleanGamesRows();
        $leaf = $this->stray();

        $this->repair();

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Games')->whereNull('uri')->first();
        $this->assertNotNull($section, 'the Games section exists');
        $this->assertSame((int) $section->id, (int) DB::table('admin_menu')->where('id', $leaf)->value('parent_id'));
        $this->assertSame('fa-gamepad', $section->icon);
        $this->assertSame('Visibility Rules', DB::table('admin_menu')->where('id', $leaf)->value('title'), 'the page is the visibility conditions; Games Settings is its own page');
        $this->assertSame(0, DB::table('admin_menu')->where('parent_id', 0)->where('uri', self::URI)->count(), 'nothing stands alone at the top');
        $recorded = DB::table('feature_panel_rows')->where(['feature_slug' => 'games', 'kind' => 'menu'])->pluck('ref_id', 'ref_key')->all();
        $this->assertSame((int) $section->id, (int) $recorded['section:Games']);
        $this->assertSame($leaf, (int) $recorded[self::URI]);
    }

    public function test_the_page_goes_into_the_section_that_is_already_there_and_ends_it(): void
    {
        $this->cleanGamesRows();
        $section = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 90, 'title' => 'Games', 'icon' => 'fa-gamepad', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 5, 'title' => 'All Games', 'icon' => 'fa-gamepad', 'uri' => 'all-games', 'created_at' => now(), 'updated_at' => now()]);
        $leaf = $this->stray();

        $this->repair();
        $this->repair();

        $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Games')->whereNull('uri')->count(), 'no second section');
        $this->assertSame(['all-games', self::URI], DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all(), 'the settings page is the last item');
        $this->assertSame($leaf, (int) DB::table('admin_menu')->where('uri', self::URI)->value('id'));
    }

    public function test_a_page_already_inside_a_section_is_left_alone(): void
    {
        $this->cleanGamesRows();
        $section = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 90, 'title' => 'Somewhere', 'icon' => 'fa-gamepad', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 3, 'title' => 'Games Settings', 'icon' => 'fa-gamepad', 'uri' => self::URI, 'created_at' => now(), 'updated_at' => now()]);

        $this->repair();

        $this->assertSame($section, (int) DB::table('admin_menu')->where('uri', self::URI)->value('parent_id'));
        $this->assertSame(0, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Games')->count());
    }
}
