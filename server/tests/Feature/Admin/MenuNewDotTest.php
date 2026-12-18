<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\MenuController;
use App\Features\PanelMenuGate;
use App\Features\PanelSlotsApplier;
use App\Models\Admin;
use App\Support\MenuNewDot;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A row planted after the menu existed (feature install, seeder back-fill) shows a red dot until the owner opens
 * the page, moves it or saves the order; it lands at the end of its level and appgo:sync-menu-order does not carry it to a reference place.
 */
final class MenuNewDotTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('admin_menu', 'is_new')) {
            $this->fail('admin_menu.is_new is missing: the migration did not run.');
        }
        // a settled menu (the first seed is done): what the tests plant is an upgrade's, not the first install's
        MenuNewDot::settle();
        MenuNewDot::forgetSettled();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(['permissions' => ['browse-pstest-log'], 'settings' => []]);
    }

    protected function tearDown(): void
    {
        MenuNewDot::forgetSettled();
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(null);
        parent::tearDown();
    }

    private function manifest(array $pages): array
    {
        return ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => [
            'panel_menu' => [['title' => 'PS Test', 'icon' => 'fa-flask', 'children' => $pages]],
            'panel_permissions' => [['key' => 'browse-pstest-log', 'legacy' => true, 'category' => 'general']],
        ]];
    }

    private function page(string $name): array
    {
        return ['title' => 'PS ' . $name, 'uri' => 'pstest/' . $name, 'permission' => 'browse-pstest-log'];
    }

    private function flag(string $uri): int
    {
        return (int) DB::table('admin_menu')->where('uri', $uri)->value('is_new');
    }

    private function arrangedFlag(string $uri): int
    {
        return (int) DB::table('admin_menu')->where('uri', $uri)->value('arranged');
    }

    private function ownerArrangedSomething(): void
    {
        DB::table('admin_menu')->where('uri', 'auth/menu')->update(['arranged' => 1]);
        $this->assertTrue(DB::table('admin_menu')->where('arranged', 1)->exists(), 'the fixture needs a row the owner arranged');
    }

    private function menuAsk(string $method, array $body, array $args = []): array
    {
        $request = Request::create('/admin/auth/menu', 'POST', $body);
        $request->headers->set('Accept', 'application/json');
        $this->app->instance('request', $request);

        return (array) $this->app->make(MenuController::class)->{$method}(...$args, ...($method === 'move' ? [$request] : []))->getData(true);
    }

    public function test_a_feature_install_plants_its_section_and_pages_as_new_at_the_end_and_an_old_row_is_not_new(): void
    {
        $this->ownerArrangedSomething();
        $lastRoot = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order');

        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');

        $this->assertSame(1, $this->flag('pstest/log'));
        $this->assertSame(1, $this->flag('pstest/one'));
        $section = DB::table('admin_menu')->where('id', DB::table('admin_menu')->where('uri', 'pstest/log')->value('parent_id'))->first();
        $this->assertSame(1, (int) $section->is_new, 'the new section carries the dot too');
        $this->assertGreaterThan($lastRoot, (int) $section->order, 'at the end of the sidebar');
        $this->assertSame(0, $this->flag('auth/menu'), 'a row that was there is not new');
    }

    public function test_a_new_page_in_a_section_the_owner_arranged_goes_below_his_pages_with_the_dot(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');
        DB::table('admin_menu')->where('uri', 'like', 'pstest/%')->update(['is_new' => 0, 'arranged' => 1]);

        $applier->apply($this->manifest([$this->page('log'), $this->page('one'), $this->page('two')]), 'pstest', true);

        $order = DB::table('admin_menu')->where('parent_id', DB::table('admin_menu')->where('uri', 'pstest/log')->value('parent_id'))->orderBy('order')->pluck('uri')->all();
        $this->assertSame('pstest/two', end($order));
        $this->assertSame(1, $this->flag('pstest/two'));
        $this->assertSame(0, $this->flag('pstest/log'), 'his pages keep no dot');
    }

    private function seenBy(int $admin, string $uri): bool
    {
        return DB::table('admin_menu_seen')->where('admin_id', $admin)->where('menu_id', DB::table('admin_menu')->where('uri', $uri)->value('id'))->exists();
    }

    public function test_opening_the_page_takes_the_dot_off_for_that_admin_and_that_row_only(): void
    {
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');

        MenuNewDot::seen('pstest/one', 501);

        $this->assertTrue($this->seenBy(501, 'pstest/one'));
        $this->assertFalse($this->seenBy(501, 'pstest/log'), 'the page nobody opened keeps its dot');
        $this->assertFalse($this->seenBy(502, 'pstest/one'), 'another admin still has the dot: one assistant opening the page does not take it from the owner');
        $this->assertSame(1, $this->flag('pstest/one'), 'the row itself is untouched (admin_menu is not written)');
    }

    public function test_a_page_without_a_dot_writes_nothing_and_does_not_move_the_sidebar_epoch(): void
    {
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log')]), 'pstest');
        DB::table('admin_menu')->where('uri', 'pstest/log')->update(['is_new' => 0]);
        $epoch = \App\Admin\Support\PanelFragmentCache::epoch();
        $rows = DB::table('admin_menu_seen')->count();

        MenuNewDot::seen('pstest/log', 501);
        MenuNewDot::seen('no/such/page', 501);
        MenuNewDot::seenBy(501, [(int) DB::table('admin_menu')->where('uri', 'pstest/log')->value('id')]);

        $this->assertSame($epoch, \App\Admin\Support\PanelFragmentCache::epoch());
        $this->assertSame($rows, DB::table('admin_menu_seen')->count());
    }

    public function test_opening_a_page_that_admin_already_saw_writes_nothing_and_does_not_bump_his_sidebar_again(): void
    {
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');
        MenuNewDot::seen('pstest/one', 501);
        $mine = Cache::get('panel_fragment_admin_epoch:501');
        $rows = DB::table('admin_menu_seen')->count();

        MenuNewDot::seen('pstest/one', 501);

        $this->assertSame($mine, Cache::get('panel_fragment_admin_epoch:501'));
        $this->assertSame($rows, DB::table('admin_menu_seen')->count());
    }

    public function test_seeing_a_dot_bumps_only_that_admins_sidebar_and_not_the_shared_epoch(): void
    {
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');
        $epoch = \App\Admin\Support\PanelFragmentCache::epoch();
        $mine = Cache::get('panel_fragment_admin_epoch:501');
        $other = Cache::get('panel_fragment_admin_epoch:502');

        MenuNewDot::seen('pstest/one', 501);

        $this->assertSame($epoch, \App\Admin\Support\PanelFragmentCache::epoch());
        $this->assertNotSame($mine, Cache::get('panel_fragment_admin_epoch:501'));
        $this->assertSame($other, Cache::get('panel_fragment_admin_epoch:502'));
    }

    public function test_a_real_get_of_the_page_by_an_admin_takes_the_dot_off(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-dot-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();
        DB::table('admin_menu')->insert(['parent_id' => 0, 'order' => 9000, 'title' => 'QA Acc', 'icon' => 'fa-x', 'uri' => 'account-settings', 'is_new' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::findOrFail($id), 'admin')->get('/admin/account-settings')->assertOk();

        $this->assertTrue($this->seenBy($id, 'account-settings'));
        $this->assertSame(1, $this->flag('account-settings'), 'the row stays new for everyone else');
    }

    public function test_a_refused_or_other_request_keeps_the_dot(): void
    {
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();
        DB::table('admin_menu')->insert(['parent_id' => 0, 'order' => 9000, 'title' => 'QA Acc', 'icon' => 'fa-x', 'uri' => 'account-settings', 'is_new' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/admin/account-settings'); // a guest is sent to the login

        $this->assertSame(0, DB::table('admin_menu_seen')->count());
    }

    public function test_moving_a_new_row_or_saving_the_order_takes_the_dot_off_for_the_admin_who_did_it_only(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-dot-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('one'), $this->page('two')]), 'pstest');
        $section = (int) DB::table('admin_menu')->where('uri', 'pstest/log')->value('parent_id');
        $one = (int) DB::table('admin_menu')->where('uri', 'pstest/one')->value('id');

        $this->assertTrue($this->menuAsk('move', ['id' => $one, 'parent_id' => $section, 'before_id' => null])['ok']);

        $this->assertTrue($this->seenBy($id, 'pstest/one'), 'moved');
        $this->assertTrue($this->seenBy($id, 'pstest/log'), 'saving the level takes the dot off every row of it, for him');
        $this->assertTrue($this->seenBy($id, 'pstest/two'));
        $this->assertFalse($this->seenBy($id + 1, 'pstest/one'), 'not for another admin');
        $this->assertSame(1, $this->flag('pstest/one'), 'admin_menu keeps is_new');
    }

    public function test_a_core_page_the_seeder_back_fills_is_new_stays_at_the_end_and_the_order_sync_does_not_move_it(): void
    {
        $settings = DB::table('admin_menu')->where('title', 'Settings')->whereNull('uri')->value('id');
        if (! $settings) {
            $this->fail('the sidebar of tree() is not on this database');
        }
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();
        $this->ownerArrangedSomething();

        (new AdminMenuRebuildSeeder())->run();
        $row = DB::table('admin_menu')->where('uri', 'account-settings')->first();
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->is_new);
        $last = (int) DB::table('admin_menu')->where('parent_id', $row->parent_id)->where('id', '!=', $row->id)->max('order');
        $this->assertGreaterThan($last, (int) $row->order, 'at the end of its section');

        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);
        $this->assertSame((int) $row->order, (int) DB::table('admin_menu')->where('id', $row->id)->value('order'), 'carried to the reference place');

        MenuNewDot::seen('account-settings', 501);
        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);
        $this->assertSame((int) $row->order, (int) DB::table('admin_menu')->where('id', $row->id)->value('order'), 'after the owner saw it, it still stays');
    }

    public function test_the_order_sync_moves_a_plain_row_to_the_reference_but_leaves_a_new_one_where_it_is(): void
    {
        $row = DB::table('admin_menu')->where('uri', 'languages')->first();
        if (! $row) {
            $this->fail('the sidebar of tree() is not on this database');
        }
        DB::table('admin_menu')->where('id', $row->id)->update(['order' => 777, 'arranged' => 0, 'is_new' => 1]);
        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);
        $this->assertSame(777, (int) DB::table('admin_menu')->where('id', $row->id)->value('order'), 'a new row is left at the end');

        DB::table('admin_menu')->where('id', $row->id)->update(['is_new' => 0]);
        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);
        $this->assertNotSame(777, (int) DB::table('admin_menu')->where('id', $row->id)->value('order'), 'control: the same row, not new, is carried to the reference');
    }

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-dot-s-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function markers(): int
    {
        return DB::table('settings')->where('key', MenuNewDot::SETTLED_KEY)->count();
    }

    public function test_nothing_is_news_until_an_admin_has_opened_the_panel_and_the_marker_is_written_once_by_that_first_page(): void
    {
        $this->ownerArrangedSomething();
        DB::table('settings')->where('key', MenuNewDot::SETTLED_KEY)->delete();
        MenuNewDot::forgetSettled();
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();

        // the install: the seeder and the features it brings plant rows, nobody has seen the menu
        (new AdminMenuRebuildSeeder())->run();
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log')]), 'pstest');
        $this->assertSame(0, $this->flag('pstest/log'), 'a feature of the first install');
        $this->assertSame(0, (int) DB::table('admin_menu')->where('is_new', 1)->count(), 'not one red dot on a system nobody has opened');
        $this->assertSame(0, $this->markers());

        // a guest asking for a page does not settle it
        $this->get('/admin/account-settings');
        $this->assertSame(0, $this->markers(), 'a refused request is not an admin opening the panel');

        // the first admin page does, once
        $admin = $this->administrator();
        $this->actingAs($admin, 'admin')->get('/admin/account-settings')->assertOk();
        $this->assertSame(1, $this->markers());
        $this->actingAs($admin, 'admin')->get('/admin/account-settings')->assertOk();
        $this->assertSame(1, $this->markers(), 'the second page keeps the first marker');

        // after it, what is planted is news
        (new PanelSlotsApplier())->apply($this->manifest([$this->page('log'), $this->page('two')]), 'pstest', true);
        $this->assertSame(1, $this->flag('pstest/two'));
        $this->assertSame(0, $this->flag('pstest/log'), 'what was there before the first look is not news');
    }

    public function test_the_migration_settles_a_system_already_in_use_and_leaves_a_new_one_alone(): void
    {
        $migration = require base_path('database/migrations/2026_12_09_100000_add_is_new_to_admin_menu.php');
        DB::table('settings')->where('key', MenuNewDot::SETTLED_KEY)->delete();
        MenuNewDot::forgetSettled();
        DB::table('admin_operation_log')->delete();

        $migration->up();
        $this->assertSame(0, $this->markers(), 'a menu nobody has entered is a new system');

        DB::table('admin_operation_log')->insert(['user_id' => 1, 'path' => 'admin', 'method' => 'GET', 'ip' => '127.0.0.1', 'input' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $migration->up();
        $this->assertSame(1, $this->markers(), 'a system with a menu and an admin who entered before');
        $migration->up();
        $this->assertSame(1, $this->markers(), 'run again: still one');
    }
}
