<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Tasks\Http\Controllers\DayController;
use Tests\TestCase;

/**
 * Panel audit 2026-11-08 (rows 7, 12, 28, 29): the check-in has one short name for its section, its page and its page title, spelled right; the
 * days page of the tasks is not called like its section, and its page title is translated.
 */
final class DailyPrizeAndTasksPanelNamesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_check_in_says_one_name_in_the_menu_and_on_the_page_in_both_languages(): void
    {
        foreach (['ar' => 'الدخول اليومي', 'en' => 'Daily Check-in'] as $locale => $name) {
            $words = json_decode((string) file_get_contents(base_path("Modules/DailyPrize/Resources/lang/{$locale}.json")), true);
            foreach (['Daily Prize', 'Weekly Check-in', 'daily prize'] as $key) {
                $this->assertSame($name, $words[$key], "{$locale}: the '{$key}' text is the one name");
            }
        }
        $this->assertLessThanOrEqual(14, mb_strlen('الدخول اليومي'), 'short enough for the menu');
    }

    public function test_no_arabic_text_of_the_two_features_has_the_misspelt_yaa(): void
    {
        foreach (['DailyPrize', 'Tasks'] as $module) {
            foreach (glob(base_path("Modules/{$module}/Resources/{lang,i18n/app}/ar*"), GLOB_BRACE) as $path) {
                $files = is_dir($path) ? (glob($path . '/*') ?: []) : [$path];
                foreach ($files as $file) {
                    $this->assertStringNotContainsString('اليومى', (string) file_get_contents($file), $file);
                }
            }
            $this->assertStringNotContainsString('اليومى', (string) file_get_contents(base_path("Modules/{$module}/Resources/lang/ar.json")));
        }
    }

    public function test_the_days_page_is_not_named_like_its_section_and_its_title_is_translated(): void
    {
        $menu = json_decode((string) file_get_contents(base_path('Modules/Tasks/feature.json')), true)['slots']['panel_menu'][0];
        $this->assertNotSame($menu['title'], $menu['children'][0]['title']);
        $this->assertSame('Task Days', $menu['children'][0]['title']);

        if (! \Nwidart\Modules\Facades\Module::isEnabled('Tasks')) {
            $this->markTestSkipped('Tasks is not enabled in this install (the switch file turns it off, or the registry refuses it: it needs rewards), so its ar.json is not loaded and the page title cannot be translated.');
        }

        app()->setLocale('ar');
        $title =(new \ReflectionMethod(DayController::class, 'title'))->invoke((new \ReflectionClass(DayController::class))->newInstanceWithoutConstructor());
        $this->assertSame('أيام المهام', $title);
        $this->assertNotSame('Day', $title);
    }

    public function test_the_migration_renames_the_old_leaf_once_and_keeps_a_name_an_admin_chose(): void
    {
        $file = base_path('Modules/Tasks/Database/Migrations/2026_11_08_100000_name_the_daily_tasks_days_leaf_apart_from_its_section.php');
        DB::table('admin_menu')->where('uri', 'days')->delete();
        $leaf = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'Daily Tasks', 'icon' => '•', 'uri' => 'days', 'permission' => 'browse-daily-task', 'created_at' => now(), 'updated_at' => now()]);
        $other = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'Daily Tasks', 'icon' => 'fa-tasks', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([1, 2] as $run) {
            (require $file)->up();
            $this->assertSame('Task Days', DB::table('admin_menu')->where('id', $leaf)->value('title'), "run {$run}");
            $this->assertSame('Daily Tasks', DB::table('admin_menu')->where('id', $other)->value('title'), 'the section row is not touched');
        }

        DB::table('admin_menu')->where('id', $leaf)->update(['title' => 'My own name']);
        (require $file)->up();
        $this->assertSame('My own name', DB::table('admin_menu')->where('id', $leaf)->value('title'));
    }

    public function test_the_check_in_is_a_direct_menu_item_in_feature_json(): void
    {
        $menu = json_decode((string) file_get_contents(base_path('Modules/DailyPrize/feature.json')), true)['slots']['panel_menu'];
        $this->assertSame([['title' => 'Weekly Check-in', 'icon' => 'fa-gift', 'after' => 'Users', 'uri' => 'daily-gift-types', 'permission' => 'browse-daily-prize']], $menu);
    }

    private function directMigration(): object
    {
        return require base_path('Modules/DailyPrize/Database/Migrations/2026_11_08_200000_make_the_daily_prize_page_a_direct_menu_item.php');
    }

    /** @return array{0:int,1:int,2:int} section, leaf, role */
    private function oldServer(string $leafTitle = 'Weekly Check-in', ?int $parent = null): array
    {
        DB::table('admin_menu')->where('uri', 'daily-gift-types')->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Daily Prize')->whereNull('uri')->delete();
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Direct tester', 'slug' => 'direct-tester-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $section = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 77, 'title' => 'Daily Prize', 'icon' => 'fa-gift', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $leaf = DB::table('admin_menu')->insertGetId(['parent_id' => $parent ?? $section, 'order' => 1, 'title' => $leafTitle, 'icon' => '•', 'uri' => 'daily-gift-types', 'permission' => 'browse-daily-prize', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$section, $leaf] as $id) {
            DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => 'daily_prize', 'kind' => 'menu', 'ref_key' => 'section:Daily Prize'], ['ref_id' => $section, 'created_at' => now()]);

        return [$section, $leaf, $role];
    }

    public function test_the_migration_lifts_the_page_out_of_its_section_and_removes_only_the_section(): void
    {
        [$section, $leaf, $role] = $this->oldServer();
        $others = DB::table('admin_menu')->whereNotIn('id', [$section, $leaf])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        foreach ([1, 2] as $run) {
            $this->directMigration()->up();
            $row = DB::table('admin_menu')->where('uri', 'daily-gift-types')->first();
            $this->assertSame($leaf, (int) $row->id, 'the same row');
            $this->assertSame(0, (int) $row->parent_id);
            $this->assertSame(77, (int) $row->order, "run {$run}: the section's place");
            $this->assertSame('fa-gift', $row->icon);
            $this->assertSame('browse-daily-prize', $row->permission);
            $this->assertFalse(DB::table('admin_menu')->where('id', $section)->exists(), 'the section is gone');
            $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $section)->exists());
            $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => $role, 'menu_id' => $leaf])->exists(), 'the role keeps the page');
            $this->assertFalse(DB::table('feature_panel_rows')->where(['feature_slug' => 'daily_prize', 'ref_key' => 'section:Daily Prize'])->exists());
        }
        $this->assertSame($others, DB::table('admin_menu')->whereNotIn('id', [$section, $leaf])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'no other menu row changed');
    }

    public function test_a_direct_row_an_install_planted_without_a_permission_gets_the_pages_own(): void
    {
        [$section, $leaf] = $this->oldServer();
        DB::table('admin_menu')->where('id', $leaf)->update(['permission' => null]);
        $this->directMigration()->up();
        $this->assertSame('browse-daily-prize', DB::table('admin_menu')->where('id', $leaf)->value('permission'));

        DB::table('admin_menu')->where('id', $leaf)->update(['permission' => 'another-permission']);
        $this->directMigration()->up();
        $this->assertSame('another-permission', DB::table('admin_menu')->where('id', $leaf)->value('permission'), 'a permission that is there is kept');
    }

    public function test_a_page_the_admin_renamed_or_moved_or_a_section_with_another_page_is_left_alone(): void
    {
        [$section, $leaf] = $this->oldServer('My own name');
        $this->directMigration()->up();
        $this->assertSame($section, (int) DB::table('admin_menu')->where('id', $leaf)->value('parent_id'), 'renamed: not touched');
        $this->assertTrue(DB::table('admin_menu')->where('id', $section)->exists());

        [$section, $leaf] = $this->oldServer();
        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 2, 'title' => 'Another page', 'icon' => '•', 'uri' => 'another-page-x', 'created_at' => now(), 'updated_at' => now()]);
        $this->directMigration()->up();
        $this->assertSame($section, (int) DB::table('admin_menu')->where('id', $leaf)->value('parent_id'), 'the section holds another page: not touched');

        [, $leaf] = $this->oldServer();
        $elsewhere = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 5, 'title' => 'Elsewhere', 'icon' => '•', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('id', $leaf)->update(['parent_id' => $elsewhere]);
        $this->directMigration()->up();
        $this->assertSame($elsewhere, (int) DB::table('admin_menu')->where('id', $leaf)->value('parent_id'), 'moved by an admin: not touched');
    }
}
