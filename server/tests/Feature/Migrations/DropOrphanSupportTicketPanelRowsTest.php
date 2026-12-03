<?php

namespace Tests\Feature\Migrations;

use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_09_000000_drop_orphan_support_ticket_panel_rows: an install made when the base still planted the tickets keeps the Support
 * section and Complaints with no owner. The two menu rows go, with their role links, ONLY when the add-on is off and no feature recorded
 * them; the complaints permissions and their grants are never touched; a row an administrator made by hand stays.
 */
class DropOrphanSupportTicketPanelRowsTest extends TestCase
{
    use DatabaseTransactions;

    private int $role;

    private string $statuses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statuses = sys_get_temp_dir() . '/qa-orphans-statuses-' . uniqid() . '.json';
        $this->role = (int) DB::table('admin_roles')->insertGetId(['name' => 'qa-orphans', 'slug' => 'qa-orphans', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'tickets')->orWhere(fn ($q) => $q->where('title', 'Support')->whereNull('uri'))->delete();
        DB::table('admin_permissions')->where('slug', 'like', '%-complaints')->delete();
        DB::table('app_features')->where('slug', 'customer_service')->delete();
        // the migration leaves a row a feature recorded: the test database plants the record of every feature, a server with no customer service has none
        DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', ['tickets', 'section:Support'])->delete();
    }

    protected function tearDown(): void
    {
        @unlink($this->statuses);
        parent::tearDown();
    }

    private function migrate(): void
    {
        $m = require base_path('database/migrations/2026_11_09_000000_drop_orphan_support_ticket_panel_rows.php');
        config(['modules.activators.file.statuses-file' => $this->statuses]);
        $m->up();
    }

    private function menu(int $parent, string $title, ?string $uri): int
    {
        $id = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 99, 'title' => $title, 'icon' => 'fa-x', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert(['role_id' => $this->role, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** @return array{support:int,complaints:int,mine:int,perm:int} */
    private function oldBase(): array
    {
        $support = $this->menu(0, 'Support', null);
        $complaints = $this->menu($support, 'Complaints', 'tickets');
        $mine = $this->menu(0, 'Quick ban', 'quick-ban');
        $perm = (int) DB::table('admin_permissions')->insertGetId(['name' => 'qa complaints', 'slug' => 'browse-complaints', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);

        return compact('support', 'complaints', 'mine', 'perm');
    }

    private function exists(int $menuId): bool
    {
        return DB::table('admin_menu')->where('id', $menuId)->exists();
    }

    private function assertAllKept(array $r): void
    {
        $this->assertTrue($this->exists($r['complaints']));
        $this->assertTrue($this->exists($r['support']));
        $this->assertSame(2, DB::table('admin_role_menu')->whereIn('menu_id', [$r['support'], $r['complaints']])->count());
    }

    private function assertPermissionKept(array $r): void
    {
        $this->assertTrue(DB::table('admin_permissions')->where('id', $r['perm'])->exists());
        $this->assertSame(1, DB::table('admin_role_permissions')->where('permission_id', $r['perm'])->count());
    }

    public function test_menu_rows_with_no_owner_go_with_their_links_and_the_permissions_and_the_admins_row_stay(): void
    {
        $r = $this->oldBase();

        $this->migrate();

        $this->assertFalse($this->exists($r['complaints']));
        $this->assertFalse($this->exists($r['support']));
        $this->assertSame(0, DB::table('admin_role_menu')->whereIn('menu_id', [$r['support'], $r['complaints']])->count());
        $this->assertTrue($this->exists($r['mine']));
        $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $r['mine'])->count());
        $this->assertPermissionKept($r);

        $this->migrate(); // twice is safe
        $this->assertPermissionKept($r);
    }

    public function test_rows_a_feature_recorded_are_left_alone(): void
    {
        $r = $this->oldBase();
        foreach ([['tickets', $r['complaints']], ['section:Support', $r['support']]] as [$key, $id]) {
            DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => 'customer_service', 'kind' => 'menu', 'ref_key' => $key], ['ref_id' => $id, 'created_at' => now()]);
        }

        $this->migrate();

        $this->assertAllKept($r);
        $this->assertPermissionKept($r);
    }

    public function test_the_add_on_switched_on_in_the_status_file_skips_everything_even_with_no_record(): void
    {
        $r = $this->oldBase();
        file_put_contents($this->statuses, json_encode(['CustomerService' => true]));

        $this->migrate();

        $this->assertAllKept($r);
    }

    public function test_the_add_on_switched_off_in_the_status_file_does_not_stop_it(): void
    {
        $r = $this->oldBase();
        file_put_contents($this->statuses, json_encode(['CustomerService' => false]));

        $this->migrate();

        $this->assertFalse($this->exists($r['complaints']));
    }

    public function test_the_add_on_on_in_app_features_skips_everything_even_with_no_record(): void
    {
        $r = $this->oldBase();
        DB::table('app_features')->insert(['slug' => 'customer_service', 'name' => 'Customer service', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate();

        $this->assertAllKept($r);
    }

    public function test_any_status_but_zero_in_app_features_counts_as_on(): void
    {
        $r = $this->oldBase();
        DB::table('app_features')->insert(['slug' => 'customer_service', 'name' => 'Customer service', 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate();

        $this->assertAllKept($r);
    }

    public function test_status_zero_in_app_features_is_off(): void
    {
        $r = $this->oldBase();
        DB::table('app_features')->insert(['slug' => 'customer_service', 'name' => 'Customer service', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate();

        $this->assertFalse($this->exists($r['complaints']));
    }
    public function test_support_stays_while_it_has_any_child(): void
    {
        $r = $this->oldBase();
        DB::table('admin_menu')->where('id', $r['mine'])->update(['parent_id' => $r['support']]);

        $this->migrate();

        $this->assertFalse($this->exists($r['complaints']));
        $this->assertTrue($this->exists($r['support']));
        $this->assertTrue($this->exists($r['mine']));
    }

    public function test_a_support_row_with_a_uri_or_nested_under_another_section_is_not_the_section(): void
    {
        $withUri = $this->menu(0, 'Support', 'help-desk');
        $other = $this->menu(0, 'Other', null);
        $nested = $this->menu($other, 'Support', null);

        $this->migrate();

        $this->assertTrue($this->exists($withUri));
        $this->assertTrue($this->exists($nested));
    }

    public function test_a_support_section_with_an_empty_string_uri_goes_when_empty(): void
    {
        $blank = $this->menu(0, 'Support', '');

        $this->migrate();

        $this->assertFalse($this->exists($blank));
    }

    public function test_installing_the_add_on_afterwards_finds_the_roles_with_their_permissions(): void
    {
        $r = $this->oldBase();
        $this->migrate();

        // this manifest is built here, so it is not the signed module that may keep a legacy slug: the test says which legacy name is allowed
        // (what it proves is that an add-on installed afterwards finds the role and its permission, not who may declare the name)
        PanelSlotsApplier::useLegacyKeys(['permissions' => ['browse-complaints'], 'settings' => []]);
        try {
            (new PanelSlotsApplier())->apply(['contract' => '2.1', 'slug' => 'customer_service', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => [
                'panel_menu' => [['title' => 'Support', 'icon' => 'fa-life-ring', 'children' => [['title' => 'Complaints', 'uri' => 'tickets', 'permission' => 'browse-complaints']]]],
                'panel_permissions' => [['key' => 'browse-complaints', 'legacy' => true, 'category' => 'general']],
            ]], 'customer_service');
        } finally {
            PanelSlotsApplier::useLegacyKeys(null);
        }

        $this->assertSame($r['perm'], (int) DB::table('admin_permissions')->where('slug', 'browse-complaints')->value('id'));
        $this->assertPermissionKept($r);
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'tickets')->exists());
    }

    public function test_it_runs_when_feature_panel_rows_does_not_exist(): void
    {
        $r = $this->oldBase();
        // renaming a table commits (DDL): the rows of this test are removed by hand afterwards
        Schema::rename('feature_panel_rows', 'qa_feature_panel_rows_away');
        try {
            $this->migrate();
            $gone = ! $this->exists($r['complaints']);
        } finally {
            Schema::rename('qa_feature_panel_rows_away', 'feature_panel_rows');
            DB::table('admin_role_menu')->where('role_id', $this->role)->delete();
            DB::table('admin_menu')->whereIn('id', [$r['support'], $r['complaints'], $r['mine']])->delete();
            DB::table('admin_role_permissions')->where('role_id', $this->role)->delete();
            DB::table('admin_permissions')->where('id', $r['perm'])->delete();
            DB::table('admin_roles')->where('id', $this->role)->delete();
        }
        $this->assertTrue($gone);
    }

    public function test_a_statuses_file_without_a_customer_service_key_still_runs_clean_and_drops_the_orphans(): void
    {
        $r = $this->oldBase();
        file_put_contents($this->statuses, json_encode(['Profile' => true]));

        $warnings = [];
        set_error_handler(function (int $no, string $str) use (&$warnings) {
            $warnings[] = $str;

            return true;
        });
        try {
            $this->migrate();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertFalse($this->exists($r['complaints']));
        $this->assertFalse($this->exists($r['support']));
        $this->assertTrue($this->exists($r['mine']));
    }
}
