<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_10_000000_drop_the_legacy_reports_table: the old user-abuse reports table, its menu row (report_users) with the panel-row record and
 * role link, and its permission (report-users) with the grants go; the neighbours with similar names (report_user, reports) stay. Twice is safe.
 * A DROP commits, so this test cleans up after itself instead of using a rolled-back transaction.
 */
class DropTheLegacyReportsTableTest extends TestCase
{
    private int $role;

    private array $made = ['menu' => [], 'perm' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->role = (int) DB::table('admin_roles')->insertGetId(['name' => 'qa-reports', 'slug' => 'qa-reports', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'report_users')->delete();
        DB::table('admin_permissions')->where('slug', 'report-users')->delete();
        Schema::dropIfExists('reports');
        DB::statement('CREATE TABLE reports (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, type varchar(255) NOT NULL)');
        DB::table('reports')->insert(['type' => 'abuse']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('reports');
        DB::table('admin_menu')->whereIn('id', $this->made['menu'])->delete();
        DB::table('admin_permissions')->whereIn('id', $this->made['perm'])->delete();
        DB::table('admin_role_menu')->where('role_id', $this->role)->delete();
        DB::table('admin_role_permissions')->where('role_id', $this->role)->delete();
        DB::table('admin_roles')->where('id', $this->role)->delete();
        DB::table('feature_panel_rows')->where('ref_key', 'like', 'report_user%')->delete();
        parent::tearDown();
    }

    private function menu(string $uri): int
    {
        $id = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'qa ' . $uri, 'icon' => 'fa-x', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert(['role_id' => $this->role, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'agencies', 'kind' => 'menu', 'ref_key' => $uri, 'ref_id' => $id, 'created_at' => now()]);

        return $this->made['menu'][] = $id;
    }

    private function perm(string $slug): int
    {
        $id = (int) DB::table('admin_permissions')->insertGetId(['name' => 'qa ' . $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->made['perm'][] = $id;
    }

    private function migrate(): void
    {
        (require base_path('database/migrations/2026_11_10_000000_drop_the_legacy_reports_table.php'))->up();
    }

    public function test_the_table_the_row_and_the_permission_go_and_the_neighbours_stay(): void
    {
        $gone = $this->menu('report_users');
        $stays = $this->menu('report_user');
        $gonePerm = $this->perm('report-users');
        $staysPerm = $this->perm('reports');

        $this->migrate();

        $this->assertFalse(Schema::hasTable('reports'));
        $this->assertFalse(DB::table('admin_menu')->where('id', $gone)->exists());
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $gone)->count());
        $this->assertSame(0, DB::table('feature_panel_rows')->where('ref_key', 'report_users')->count());
        $this->assertFalse(DB::table('admin_permissions')->where('id', $gonePerm)->exists());
        $this->assertSame(0, DB::table('admin_role_permissions')->where('permission_id', $gonePerm)->count());

        $this->assertTrue(DB::table('admin_menu')->where('id', $stays)->exists());
        $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $stays)->count());
        $this->assertSame(1, DB::table('feature_panel_rows')->where('ref_key', 'report_user')->count());
        $this->assertTrue(DB::table('admin_permissions')->where('id', $staysPerm)->exists());
        $this->assertSame(1, DB::table('admin_role_permissions')->where('permission_id', $staysPerm)->count());
    }

    public function test_running_it_twice_is_safe(): void
    {
        $this->menu('report_users');
        $this->perm('report-users');

        $this->migrate();
        $this->migrate();

        $this->assertFalse(Schema::hasTable('reports'));
        $this->assertSame(0, DB::table('admin_menu')->where('uri', 'report_users')->count());
    }

    public function test_the_fresh_install_snapshot_no_longer_creates_reports(): void
    {
        $this->assertStringNotContainsString('CREATE TABLE `reports`', (string) file_get_contents(base_path('database/schema/mysql-schema.sql')));
    }
}
