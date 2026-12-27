<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Database\UpgradeTasks\MoveTheReportsPageIntoAgencies;
use Tests\TestCase;

/**
 * Owner 11-29: the Reports page is an agencies page. It sits at the end of the Agencies section as "Agencies & Hosts Reports" and the empty section
 * Reports goes; a server that has the old menu gets the same by the upgrade, with no data, permission, route or other row touched.
 */
final class MoveTheReportsPageIntoAgenciesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a seeded test database may carry any of these rows; the cases plant the menu as the old server had it
        DB::table('admin_menu')->whereIn('uri', ['reports', 'agencies'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->whereNull('uri')->whereIn('title', ['Reports', 'Agencies'])->delete();
    }

    /** @return array{agencies: int, leaf: int, last: int, reports: int, report: int} */
    private function plantTheOldMenu(string $agenciesTitle = 'Agencies', string $reportTitle = 'Reports'): array
    {
        $agencies = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9300, 'title' => $agenciesTitle, 'icon' => 'fa-building', 'uri' => null]);
        $leaf = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $agencies, 'order' => 1, 'title' => 'Host Agencies', 'icon' => '•', 'uri' => 'agencies']);
        $last = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $agencies, 'order' => 6, 'title' => 'Agency Settings', 'icon' => '•', 'uri' => 'agency-settings']);
        $reports = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9301, 'title' => 'Reports', 'icon' => 'fa-line-chart', 'uri' => null]);
        $report = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $reports, 'order' => 1, 'title' => $reportTitle, 'icon' => '•', 'uri' => 'reports', 'permission' => 'browse-reports']);
        DB::table('admin_role_menu')->where('role_id', 7001)->delete();
        DB::table('admin_role_menu')->insert(['role_id' => 7001, 'menu_id' => $reports]);
        DB::table('admin_role_menu')->insert(['role_id' => 7001, 'menu_id' => $report]);

        return compact('agencies', 'leaf', 'last', 'reports', 'report');
    }

    private function row(int $id): ?object
    {
        return DB::table('admin_menu')->where('id', $id)->first();
    }

    public function test_the_page_moves_to_the_end_of_agencies_with_the_new_title_and_the_empty_section_goes(): void
    {
        $m = $this->plantTheOldMenu();

        $this->assertSame(2, (new MoveTheReportsPageIntoAgencies())->run());

        $row = $this->row($m['report']);
        $this->assertSame($m['agencies'], (int) $row->parent_id);
        $this->assertSame('Agencies & Hosts Reports', $row->title);
        $this->assertSame('reports', $row->uri);
        $this->assertSame('browse-reports', $row->permission, 'the permission stays');
        $this->assertLessThan((int) $this->row($m['last'])->order, (int) $row->order, 'before the settings page: a section ends with its settings (owner 11-05)');
        $this->assertSame(
            'agency-settings',
            DB::table('admin_menu')->where('parent_id', $m['agencies'])->orderByDesc('order')->value('uri'),
            'the settings page is the last one of the section'
        );
        $this->assertNull($this->row($m['reports']), 'the empty section Reports goes');
        $this->assertSame(1, DB::table('admin_menu')->where('uri', 'reports')->count(), 'the page is moved, not copied');
        $this->assertNotNull($this->row($m['leaf']));
        $this->assertNotNull($this->row($m['last']));
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $m['reports'])->count(), 'no link left to the removed section');
    }

    public function test_a_role_that_saw_the_page_sees_the_agencies_section_too(): void
    {
        $m = $this->plantTheOldMenu();

        (new MoveTheReportsPageIntoAgencies())->run();

        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => 7001, 'menu_id' => $m['report']])->exists(), 'the link to the page stays');
        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => 7001, 'menu_id' => $m['agencies']])->exists());
    }

    public function test_a_role_that_sees_the_section_and_the_page_is_linked_once_and_one_that_sees_only_the_section_is_not_given_the_page(): void
    {
        $m = $this->plantTheOldMenu();
        DB::table('admin_role_menu')->whereIn('role_id', [7002, 7003])->delete();
        DB::table('admin_role_menu')->insert([
            ['role_id' => 7002, 'menu_id' => $m['agencies']],
            ['role_id' => 7002, 'menu_id' => $m['report']],
            ['role_id' => 7003, 'menu_id' => $m['agencies']],
        ]);

        (new MoveTheReportsPageIntoAgencies())->run();

        $this->assertSame(1, DB::table('admin_role_menu')->where(['role_id' => 7002, 'menu_id' => $m['agencies']])->count(), 'linked once, not twice');
        $this->assertTrue(DB::table('admin_role_menu')->where(['role_id' => 7002, 'menu_id' => $m['report']])->exists());
        $this->assertFalse(DB::table('admin_role_menu')->where(['role_id' => 7003, 'menu_id' => $m['report']])->exists(), 'a role that never saw the page is not given it');
    }

    public function test_the_move_leaves_the_settings_page_last_whatever_order_the_old_menu_had(): void
    {
        $m = $this->plantTheOldMenu();
        // an old menu where the settings page is not the highest (the pages after it are the ones the owner's rule moves up)
        DB::table('admin_menu')->where('id', $m['last'])->update(['order' => 3]);
        $join = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $m['agencies'], 'order' => 5, 'title' => 'Join Requests', 'icon' => '•', 'uri' => 'agency_join_requests']);

        (new MoveTheReportsPageIntoAgencies())->run();

        $orders = DB::table('admin_menu')->where('parent_id', $m['agencies'])->orderBy('order')->pluck('uri')->all();
        $this->assertSame('agency-settings', end($orders), 'the settings page is the last');
        $this->assertContains('reports', $orders);
        $this->assertNotNull($this->row($join));
    }

    public function test_a_renamed_agencies_section_is_found_by_its_page_and_a_chosen_title_is_kept(): void
    {
        $m = $this->plantTheOldMenu('Wakalat', 'My reports');

        (new MoveTheReportsPageIntoAgencies())->run();

        $row = $this->row($m['report']);
        $this->assertSame($m['agencies'], (int) $row->parent_id);
        $this->assertSame('My reports', $row->title);
    }

    public function test_a_section_that_still_holds_another_row_stays(): void
    {
        $m = $this->plantTheOldMenu();
        $other = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $m['reports'], 'order' => 2, 'title' => 'Other page', 'icon' => '•', 'uri' => 'other-report-page']);

        $this->assertSame(1, (new MoveTheReportsPageIntoAgencies())->run());

        $this->assertNotNull($this->row($m['reports']));
        $this->assertSame($m['reports'], (int) $this->row($other)->parent_id);
    }

    public function test_a_page_the_admin_arranged_is_left_where_he_put_it(): void
    {
        if (! Schema::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('this menu has no arranged column');
        }
        $m = $this->plantTheOldMenu();
        DB::table('admin_menu')->where('id', $m['report'])->update(['arranged' => 1]);

        $this->assertSame(0, (new MoveTheReportsPageIntoAgencies())->run());

        $this->assertSame($m['reports'], (int) $this->row($m['report'])->parent_id);
    }

    public function test_it_runs_once_and_does_nothing_on_a_menu_that_is_already_right(): void
    {
        $m = $this->plantTheOldMenu();
        $task = new MoveTheReportsPageIntoAgencies();

        $task->run();
        $this->assertSame(0, $task->run());

        DB::table('admin_menu')->where('uri', 'reports')->delete();
        $this->assertSame(0, $task->run(), 'no page, nothing to move');
        $this->assertNotNull($this->row($m['agencies']));
    }

    public function test_the_manifest_plants_the_page_in_agencies_and_has_no_reports_section(): void
    {
        $feature = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/feature.json'), true);
        $menu = $this->findKey($feature, 'panel_menu');
        $this->assertNotSame([], $menu);
        $this->assertSame(['Agencies'], array_column($menu, 'title'), 'no section Reports');
        $children = array_column($menu[0]['children'], null, 'uri');
        $this->assertSame('Agencies & Hosts Reports', $children['reports']['title']);
        $this->assertSame('browse-reports', $children['reports']['permission']);
        $uris = array_keys($children);
        $this->assertSame('agency-settings', end($uris), 'the settings page is the last of the section (owner 11-05)');
        $this->assertSame('reports', $uris[count($uris) - 2], 'the reports page is right before it');

        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/lang/ar.json'), true);
        $this->assertSame('تقارير الوكالات والمضيفين', $ar['Agencies & Hosts Reports'] ?? null);
        $this->assertContains(MoveTheReportsPageIntoAgencies::class, array_map(
            fn ($t) => ltrim((string) $t, '\\'),
            $this->findKey($feature, 'upgrade_tasks')
        ));
    }

    private function findKey(array $a, string $name): array
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveArrayIterator($a), \RecursiveIteratorIterator::SELF_FIRST) as $key => $value) {
            if ($key === $name) {
                return $value;
            }
        }

        return [];
    }
}
