<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner decision 2026-11-06: the daily check-in and the daily tasks are two things (the tasks an add-on of the check-in) and each has its
 * own section in the panel with its page inside, like Achievement and Badge: not a leaf among the Users pages. The feature.json says so for a
 * new install, and one migration of each feature moves the row an older server already has (same row, same id, same permission, same role
 * bindings) into its section.
 */
final class DailyPrizeAndTasksHaveTheirOwnPanelSectionTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string,array{0:string,1:string,2:string,3:string,4:string,5:string}> module, slug, section, uri, permission, migration */
    public static function features(): array
    {
        return [
            'daily_prize' => ['DailyPrize', 'daily_prize', 'Daily Prize', 'daily-gift-types', 'browse-daily-prize', '2026_11_06_100000_move_the_daily_prize_leaf_into_its_own_section.php'],
            'daily_tasks' => ['Tasks', 'daily_tasks', 'Daily Tasks', 'days', 'browse-daily-task', '2026_11_06_100100_move_the_daily_tasks_leaf_into_its_own_section.php'],
        ];
    }

    /** @return array<string,array{0:string,1:string,2:string,3:string,4:string}> the tasks only: the check-in has one page, a direct menu item since 1.3.5 (DailyPrizeAndTasksPanelNamesTest) */
    public static function featuresWithASection(): array
    {
        return ['daily_tasks' => array_slice(self::features()['daily_tasks'], 0, 5)];
    }

    /** @dataProvider featuresWithASection */
    public function test_the_feature_json_plants_its_own_section_with_the_page_inside(string $module, string $slug, string $section, string $uri, string $permission): void
    {
        $menu = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true)['slots']['panel_menu'];

        $this->assertCount(1, $menu);
        $this->assertSame($section, $menu[0]['title'], 'a section of its own, not the Users section');
        $this->assertStringStartsWith('fa-', (string) ($menu[0]['icon'] ?? ''), 'the section has its icon');
        $this->assertSame([['title' => $menu[0]['children'][0]['title'], 'uri' => $uri, 'permission' => $permission]], $menu[0]['children'], 'its page, inside it');
    }

    /** @dataProvider features */
    public function test_the_migration_moves_the_leaf_of_an_old_server_into_its_section_and_touches_nothing_else(string $module, string $slug, string $section, string $uri, string $permission, string $file): void
    {
        $users = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Users')->whereNull('uri')->value('id');
        $this->assertGreaterThan(0, $users, 'precondition: the Users section exists');
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Daily section tester', 'slug' => 'daily-section-tester-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', $uri)->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', $section)->whereNull('uri')->delete();
        $leaf = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $users, 'order' => 99, 'title' => 'Old title', 'icon' => '•', 'uri' => $uri, 'permission' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->where('menu_id', $leaf)->delete();
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $leaf, 'created_at' => now(), 'updated_at' => now()]);
        $others = DB::table('admin_menu')->where('id', '!=', $leaf)->orderBy('id')->get(['id', 'parent_id', 'order', 'title', 'uri'])->map(fn ($r) => (array) $r)->all();

        $path = base_path("Modules/{$module}/Database/Migrations/{$file}");
        $this->assertFileExists($path);
        foreach ([1, 2] as $run) { // twice: it is safe to run again
            (require $path)->up();

            $row = DB::table('admin_menu')->where('uri', $uri)->first();
            $this->assertSame($leaf, (int) $row->id, 'the same row, not a copy');
            $this->assertSame($permission, $row->permission);
            $parent = DB::table('admin_menu')->where('id', $row->parent_id)->first();
            $this->assertSame($section, $parent->title, "run {$run}: inside its own section");
            $this->assertSame(0, (int) $parent->parent_id);
            $this->assertNull($parent->uri);
            $this->assertStringStartsWith('fa-', (string) $parent->icon);
            $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->where('title', $section)->count(), 'one section, however many runs');
            $this->assertTrue(DB::table('admin_role_menu')->where('role_id', $role)->where('menu_id', $parent->id)->exists(), 'the role that saw the page sees the section');
            $this->assertTrue(DB::table('admin_role_menu')->where('role_id', $role)->where('menu_id', $leaf)->exists(), 'and keeps the page');
            $this->assertTrue(DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'menu', 'ref_key' => 'section:' . $section])->exists(), 'the section is recorded as the feature own, so the module off hides it');
        }
        $this->assertSame($others, DB::table('admin_menu')->where('id', '!=', $leaf)->where('title', '!=', $section)->orderBy('id')->get(['id', 'parent_id', 'order', 'title', 'uri'])->map(fn ($r) => (array) $r)->all(), 'no other menu row moved or changed');
    }

    /** @dataProvider features */
    public function test_a_server_without_the_leaf_gets_no_empty_section(string $module, string $slug, string $section, string $uri, string $permission, string $file): void
    {
        DB::table('admin_menu')->where('uri', $uri)->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', $section)->whereNull('uri')->delete();

        (require base_path("Modules/{$module}/Database/Migrations/{$file}"))->up();

        $this->assertSame(0, DB::table('admin_menu')->where('title', $section)->count());
    }

    private const POSITION = [
        'Modules/DailyPrize/Database/Migrations/2026_11_06_200000_put_the_daily_prize_section_after_users.php',
        'Modules/Tasks/Database/Migrations/2026_11_06_200100_put_the_daily_tasks_section_after_the_daily_prize_one.php',
    ];

    /** a server that ran the first migrations: both sections stand at the end of the menu, after everything */
    private function oldOrderServer(bool $withPrize): array
    {
        $users = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Users')->whereNull('uri')->value('id');
        $this->assertGreaterThan(0, $users, 'precondition: the Users section exists');
        DB::table('admin_menu')->whereIn('uri', ['daily-gift-types', 'days'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->whereIn('title', ['Daily Prize', 'Daily Tasks'])->whereNull('uri')->delete();
        $usersOrder = (int) DB::table('admin_menu')->where('id', $users)->value('order');
        $row = fn (int $parent, int $order, string $title, ?string $uri) => (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => $order, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'permission' => null, 'created_at' => now(), 'updated_at' => now()]);
        $next = $row(0, $usersOrder + 1, 'Section next to Users', null);
        $row(0, $usersOrder + 2, 'Another section', null);
        $end = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order');
        $ids = ['next' => $next];
        if ($withPrize) {
            $ids['prize'] = $row(0, ++$end, 'Daily Prize', null);
            $row($ids['prize'], 1, 'Weekly Check-in', 'daily-gift-types');
        }
        $ids['tasks'] = $row(0, ++$end, 'Daily Tasks', null);
        $row($ids['tasks'], 1, 'Daily Tasks', 'days');
        $ids['users'] = $users;

        return $ids;
    }

    private function topOrder(): array
    {
        return DB::table('admin_menu')->where('parent_id', 0)->orderBy('order')->orderBy('id')->pluck('title', 'id')->all();
    }

    public function test_an_old_server_gets_the_two_sections_right_after_users_one_behind_the_other_and_the_rest_moves_down(): void
    {
        $ids = $this->oldOrderServer(true);
        $before = array_values(array_diff_key($this->topOrder(), [$ids['prize'] => 1, $ids['tasks'] => 1]));

        foreach ([1, 2] as $run) { // twice: safe to run again, and the second run moves nothing
            foreach (self::POSITION as $m) {
                (require base_path($m))->up();
            }
            $order = $this->topOrder();
            $titles = array_values($order);
            $at = array_search('Users', $titles, true);
            $this->assertSame('Daily Prize', $titles[$at + 1], "run {$run}: the check-in section right after Users");
            $this->assertSame('Daily Tasks', $titles[$at + 2], "run {$run}: the tasks section behind it");
            $this->assertSame($before, array_values(array_diff_key($order, [$ids['prize'] => 1, $ids['tasks'] => 1])), 'the other sections keep their order, only moved down');
            $this->assertSame($ids['prize'], (int) DB::table('admin_menu')->where('uri', 'daily-gift-types')->value('parent_id'), 'the pages stay in their sections');
            $this->assertSame($ids['tasks'], (int) DB::table('admin_menu')->where('uri', 'days')->value('parent_id'));
            $snap[$run] = DB::table('admin_menu')->orderBy('id')->pluck('order', 'id')->all();
        }
        $this->assertSame($snap[1], $snap[2], 'the second run changes no order');
    }

    public function test_the_tasks_section_alone_goes_right_after_users(): void
    {
        $ids = $this->oldOrderServer(false);

        foreach (self::POSITION as $m) {
            (require base_path($m))->up();
        }

        $titles = array_values($this->topOrder());
        $this->assertSame('Daily Tasks', $titles[array_search('Users', $titles, true) + 1]);
    }
}
