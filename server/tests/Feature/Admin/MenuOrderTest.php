<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\MenuController;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Menu Order (auth/menu): every change is one request that is saved at once, a bad drop is refused, and what the owner arranged
 * survives the seeders and appgo:sync-menu-order.
 */
class MenuOrderTest extends TestCase
{
    use DatabaseTransactions;

    private int $section;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('admin_menu.arranged is missing: migrate the test database.');
        }
        // the test database may lack a page of tree() the seeder insists on; a transaction rolls this back
        if (! DB::table('admin_menu')->where('uri', 'account-settings')->exists() && ($settings = DB::table('admin_menu')->where('title', 'Settings')->whereNull('uri')->value('id'))) {
            $this->row((int) $settings, 'Account Settings', 'account-settings', 99);
        }
        $this->section = $this->row(0, 'QA Section A', null, 90);
        $this->other = $this->row(0, 'QA Section B', null, 91);
    }

    private function row(int $parent, string $title, ?string $uri, int $order): int
    {
        return (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => $order, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string,mixed> the JSON of the controller's answer, or the 422 it aborted with */
    private function ask(string $method, array $body, array $args = []): array
    {
        $request = Request::create('/admin/auth/menu', 'POST', $body);
        $request->headers->set('Accept', 'application/json');
        $this->app->instance('request', $request);
        try {
            return (array) $this->app->make(MenuController::class)->{$method}(...$args, ...($method === 'move' ? [$request] : []))->getData(true);
        } catch (HttpResponseException $e) {
            return $e->getResponse()->getData(true) + ['status' => $e->getResponse()->getStatusCode()];
        } catch (ValidationException $e) {
            return ['ok' => false, 'errors' => $e->errors(), 'status' => 422];
        }
    }

    private function place(int $id): array
    {
        $row = DB::table('admin_menu')->where('id', $id)->first();

        return [(int) $row->parent_id, (int) $row->order, (int) $row->arranged];
    }

    public function test_a_drop_into_a_section_is_saved_in_place_and_marks_the_rows_as_the_owners(): void
    {
        $a = $this->row($this->section, 'QA A1', 'qa-a1', 1);
        $b = $this->row($this->section, 'QA A2', 'qa-a2', 2);
        $c = $this->row($this->other, 'QA B1', 'qa-b1', 1);

        $this->assertTrue($this->ask('move', ['id' => $c, 'parent_id' => $this->section, 'before_id' => $b])['ok']);

        $this->assertSame([$this->section, 2, 1], $this->place($c));
        $this->assertSame([$this->section, 1, 1], $this->place($a));
        $this->assertSame([$this->section, 3, 1], $this->place($b));
    }

    public function test_a_section_inside_a_section_and_a_row_inside_itself_are_refused_and_nothing_moves(): void
    {
        $page = $this->row($this->section, 'QA A1', 'qa-a1', 1);

        $this->assertSame(422, $this->ask('move', ['id' => $this->other, 'parent_id' => $this->section, 'before_id' => null])['status']);
        $this->assertSame(422, $this->ask('move', ['id' => $page, 'parent_id' => $page, 'before_id' => null])['status']);
        $this->assertSame(422, $this->ask('move', ['id' => $page, 'parent_id' => 99999999, 'before_id' => null])['status']);
        $this->assertSame([0, 91, 0], $this->place($this->other));
        $this->assertSame([$this->section, 1, 0], $this->place($page));
    }

    public function test_an_edit_and_a_remove_are_saved_at_once_and_a_removed_row_is_kept_to_bring_back(): void
    {
        $page = $this->row($this->section, 'QA A1', 'qa-a1', 1);

        $this->assertTrue($this->ask('update', ['parent_id' => $this->other, 'title' => 'Renamed', 'icon' => 'fa-users', 'uri' => 'qa-new', 'roles' => []], [$page])['ok']);
        $row = DB::table('admin_menu')->where('id', $page)->first();
        $this->assertSame([$this->other, 'Renamed', 'fa-users', 'qa-new'], [(int) $row->parent_id, $row->title, $row->icon, $row->uri]);

        $this->assertTrue($this->ask('destroy', [], [$page])['ok']);
        $this->assertSame(1, (int) DB::table('admin_menu')->where('id', $page)->value('hidden'));
        $this->assertTrue($this->ask('restore', [], [$page])['ok']);
        $this->assertSame(0, (int) DB::table('admin_menu')->where('id', $page)->value('hidden'));
    }

    public function test_a_page_inside_a_section_without_an_address_and_an_icon_that_is_not_one_are_refused(): void
    {
        $this->assertArrayHasKey('uri', $this->ask('store', ['parent_id' => $this->section, 'title' => 'QA', 'icon' => 'fa-bars', 'uri' => '', 'roles' => []])['errors']);
        $this->assertArrayHasKey('icon', $this->ask('store', ['parent_id' => 0, 'title' => 'QA', 'icon' => 'x" onclick="1', 'uri' => 'qa', 'roles' => []])['errors']);
        $this->assertArrayHasKey('uri', $this->ask('store', ['parent_id' => 0, 'title' => 'QA', 'icon' => 'fa-bars', 'uri' => 'javascript:alert(1)', 'roles' => []])['errors']);
    }

    public function test_an_address_with_a_double_slash_is_refused_it_would_leave_the_site(): void
    {
        foreach (['//evil.example/x', '/admin//evil.example', 'a//b'] as $uri) {
            $this->assertArrayHasKey('uri', $this->ask('store', ['parent_id' => 0, 'title' => 'QA', 'icon' => 'fa-bars', 'uri' => $uri, 'roles' => []])['errors'], $uri);
        }
        $this->assertArrayNotHasKey('uri', $this->ask('store', ['parent_id' => 0, 'title' => 'QA', 'icon' => 'fa-bars', 'uri' => 'https://example.com/a', 'roles' => []])['errors'] ?? []);
    }

    public function test_the_send_notification_row_an_old_server_still_has_is_removed_unless_the_add_on_owns_it(): void
    {
        $id = $this->row(0, 'Send Notification', 'official_msgs', 92);
        DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => $id]);

        (new AdminMenuRebuildSeeder())->run();
        $this->assertFalse(DB::table('admin_menu')->where('uri', 'official_msgs')->exists(), 'the page moved to customer_service: the base row is a 404');
        $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $id)->exists());

        if (Schema::hasTable('feature_panel_rows')) {
            $id = $this->row(0, 'Send Notification', 'official_msgs', 92);
            DB::table('feature_panel_rows')->insert(['feature_slug' => 'customer_service', 'kind' => 'menu', 'ref_key' => 'official_msgs', 'ref_id' => $id, 'created_at' => now()]);
            (new AdminMenuRebuildSeeder())->run();
            $this->assertTrue(DB::table('admin_menu')->where('id', $id)->exists(), 'the add-on recorded the row: it stays');
        }
    }

    public function test_a_page_the_owner_moved_stays_where_it_is_after_the_seeder_and_the_order_sync(): void
    {
        $dev = DB::table('admin_menu')->where('title', 'For Developers')->whereNull('uri')->value('id');
        $menu = DB::table('admin_menu')->where('uri', 'auth/menu')->value('id');
        if (! $dev || ! $menu) {
            $this->markTestSkipped('the sidebar of tree() is not on this database');
        }
        $this->assertTrue($this->ask('move', ['id' => $menu, 'parent_id' => $this->section, 'before_id' => null])['ok']);

        (new AdminMenuRebuildSeeder())->run();
        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);

        $this->assertSame($this->section, (int) DB::table('admin_menu')->where('id', $menu)->value('parent_id'), 'a seeder or a sync put the owner\'s row back');
    }

    public function test_an_old_install_missing_a_page_of_the_tree_gets_it_without_moving_the_owners_rows(): void
    {
        $settings = DB::table('admin_menu')->where('title', 'Settings')->whereNull('uri')->value('id');
        $languages = DB::table('admin_menu')->where('uri', 'languages')->first();
        if (! $settings || ! $languages) {
            $this->markTestSkipped('the sidebar of tree() is not on this database');
        }
        // the install is older than the page, the owner renamed the section and arranged another row
        DB::table('admin_menu')->where('uri', 'account-settings')->delete();
        DB::table('admin_menu')->where('id', $settings)->update(['title' => 'QA my settings']);
        DB::table('admin_menu')->where('id', $languages->id)->update(['order' => 77, 'arranged' => 1]);

        (new AdminMenuRebuildSeeder())->run();

        $row = DB::table('admin_menu')->where('uri', 'account-settings')->first();
        $this->assertNotNull($row, 'the page the tree has and this install lacked was not added');
        $this->assertSame($settings, (int) $row->parent_id, 'it goes to the section its sibling pages sit in');
        $this->assertSame('browse-delete-account-details', $row->permission);
        $this->assertSame([77, 1], [(int) DB::table('admin_menu')->where('id', $languages->id)->value('order'), (int) DB::table('admin_menu')->where('id', $languages->id)->value('arranged')]);
        $this->assertSame(1, DB::table('admin_menu')->where('uri', 'account-settings')->count());
    }

    public function test_renaming_the_sections_does_not_rebuild_the_whole_sidebar(): void
    {
        $roles = DB::table('admin_menu')->where('uri', 'auth/roles')->first();
        if (! $roles) {
            $this->markTestSkipped('the sidebar of tree() is not on this database');
        }
        DB::table('admin_menu')->whereNull('uri')->where('parent_id', 0)->whereIn('title', ['Users & Permissions', 'For Developers'])->update(['title' => 'QA renamed']);
        $before = DB::table('admin_menu')->count();

        (new AdminMenuRebuildSeeder())->run();

        $this->assertSame(1, DB::table('admin_menu')->where('uri', 'auth/roles')->count());
        $this->assertSame($before, DB::table('admin_menu')->count(), 'the seeder added or removed rows of a sidebar the owner had renamed');
    }
}
