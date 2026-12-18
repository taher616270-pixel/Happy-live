<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\MenuNewDot;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The sidebar row whose admin_menu.is_new is 1 shows a small red dot (class crs-dot, the kit's danger colour in panel-shell.css)
 * beside its title, and so does the section that holds such a row at any depth; a row that is not new, and a section without one, draw none; once the owner
 * has opened the page (MarkMenuPageSeen) the sidebar of the next page has none. The server clears it, so there is no script to test.
 */
final class MenuNewDotIsDrawnTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-dotdraw-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-Dot',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function leaf(int $id, string $title, int $new): array
    {
        return ['id' => $id, 'title' => $title, 'uri' => 'qa-dot-' . $id, 'icon' => 'fa-bars', 'is_new' => $new, 'children' => []];
    }

    private function render(array $items): string
    {
        return Blade::render("@each('vendor.admin.partials.menu', \$items, 'item')", ['items' => $items]);
    }

    public function test_a_new_row_draws_the_dot_after_its_title_and_a_plain_one_does_not(): void
    {
        $html = $this->render([$this->leaf(9201, 'QA New Row', 1), $this->leaf(9202, 'QA Plain Row', 0)]);

        $this->assertMatchesRegularExpression('#<span class="crs-title">QA New Row</span><span class="crs-dot" aria-hidden="true"></span>#', $html);
        $this->assertDoesNotMatchRegularExpression('#QA Plain Row</span><span class="crs-dot#', $html);
        $this->assertSame(1, substr_count($html, 'crs-dot'), 'one dot for the one new row');
    }

    public function test_a_section_holding_a_new_row_at_any_depth_draws_the_dot_and_one_without_does_not(): void
    {
        $inner = ['id' => 9211, 'title' => 'QA Inner', 'uri' => 'qa-dot-inner', 'icon' => 'fa-bars', 'is_new' => 0, 'children' => [$this->leaf(9212, 'QA Deep New', 1)]];
        $with = ['id' => 9210, 'title' => 'QA Section With', 'uri' => '', 'icon' => 'fa-bars', 'is_new' => 0, 'children' => [$inner]];
        $without = ['id' => 9220, 'title' => 'QA Section Without', 'uri' => '', 'icon' => 'fa-bars', 'is_new' => 0, 'children' => [$this->leaf(9221, 'QA Old Page', 0)]];

        $html = $this->render([$with, $without]);

        $this->assertMatchesRegularExpression('#<span class="crs-title">QA Section With</span><span class="crs-dot" aria-hidden="true"></span>#', $html);
        $this->assertMatchesRegularExpression('#<span class="crs-title">QA Inner</span><span class="crs-dot#', $html, 'the middle section holds it too');
        $this->assertMatchesRegularExpression('#<span class="crs-title">QA Deep New</span><span class="crs-dot#', $html);
        $this->assertDoesNotMatchRegularExpression('#QA Section Without</span><span class="crs-dot#', $html);
        $this->assertSame(3, substr_count($html, 'crs-dot'));
    }

    public function test_a_row_this_admin_has_seen_draws_no_dot_and_a_row_he_has_not_seen_still_does(): void
    {
        $me = (int) \Encore\Admin\Facades\Admin::user()->id;
        DB::table('admin_menu_seen')->insert(['admin_id' => $me, 'menu_id' => 9301, 'created_at' => now()]);
        DB::table('admin_menu_seen')->insert(['admin_id' => $me + 1000, 'menu_id' => 9302, 'created_at' => now()]);

        $html = $this->render([$this->leaf(9301, 'QA Seen By Me', 1), $this->leaf(9302, 'QA Seen By Other', 1)]);

        $this->assertDoesNotMatchRegularExpression('#QA Seen By Me</span><span class="crs-dot#', $html);
        $this->assertMatchesRegularExpression('#QA Seen By Other</span><span class="crs-dot#', $html, 'what another admin saw is still new for me');
    }

    public function test_the_dot_is_in_the_sidebar_of_a_real_page_and_gone_after_the_page_was_opened(): void
    {
        MenuNewDot::forgetSettled();
        Cache::flush();
        DB::table('admin_menu')->update(['is_new' => 0]);
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();
        DB::table('admin_menu')->insert(['parent_id' => 0, 'order' => 9000, 'title' => 'QA Dot Acc', 'icon' => 'fa-x', 'uri' => 'account-settings', 'is_new' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $first = $this->get('/admin/account-settings')->assertOk()->getContent();
        $this->assertStringContainsString('<span class="crs-title">QA Dot Acc</span><span class="crs-dot"', $first, 'the sidebar draws the new row with its dot');

        // one process, two requests: laravel-admin keeps the menu it read in the Admin object for the rest of the request, so the next request starts with none
        // (a real one is a new process or a flushed worker). The sidebar cache is NOT touched: its epoch has to move by itself when the page is opened.
        $admin = \Encore\Admin\Facades\Admin::getFacadeRoot();
        $menu = new \ReflectionProperty($admin, 'menu');
        $menu->setAccessible(true);
        $menu->setValue($admin, []);
        $second = $this->get('/admin/account-settings')->assertOk()->getContent();
        $this->assertStringContainsString('QA Dot Acc', $second, 'the row is still there');
        $this->assertStringNotContainsString('QA Dot Acc</span><span class="crs-dot', $second, 'the page was opened: the sidebar draws no dot on its row');
    }

    public function test_the_dot_is_the_kit_danger_colour_not_a_fixed_one(): void
    {
        $css = (string) file_get_contents(base_path('public/css/panel-shell.css'));

        $this->assertMatchesRegularExpression('#\.crs-dot\s*\{[^}]*background:\s*var\(--danger\)#', $css);
        $this->assertDoesNotMatchRegularExpression('#\.crs-dot\s*\{[^}]*(\#[0-9a-fA-F]{3,8}|rgb)#', $css);
    }
}
