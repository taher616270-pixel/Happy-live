<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The base alone, at a buyer's: `migrate` runs these two migrations on a database that has none of a feature's tables, and again on every later deploy.
 *   - 2026_11_10_000000_drop_the_legacy_reports_table: the `reports` table, the report_users menu row and the report-users permission;
 *   - 2026_11_11_000100_remove_the_retired_appearance_settings: the retired appearance rows of `settings` and the pictures only they pointed at.
 * They name no table a feature owns (regions and images appear in their comments and in the upload folder of a path), and they ask hasTable()
 * about every table that may be missing. Proved by running them: on a database with no table at all, on one with the tables and the rows, and twice.
 */
class RetiredReportsAndAppearanceMigrationsRunOnAnyBaseTest extends TestCase
{
    private const REPORTS = 'database/migrations/2026_11_10_000000_drop_the_legacy_reports_table.php';

    private const APPEARANCE = 'database/migrations/2026_11_11_000100_remove_the_retired_appearance_settings.php';

    /** what this test put in the shared test database: it cannot ride a transaction (dropping a table commits), so it is taken out by id */
    private array $made = ['menus' => [], 'roles' => [], 'permissions' => []];

    protected function tearDown(): void
    {
        DB::table('admin_role_menu')->whereIn('menu_id', $this->made['menus'])->delete();
        DB::table('admin_menu')->whereIn('id', $this->made['menus'])->delete();
        DB::table('admin_role_permissions')->whereIn('permission_id', $this->made['permissions'])->delete();
        DB::table('admin_permissions')->whereIn('id', $this->made['permissions'])->delete();
        DB::table('admin_roles')->whereIn('id', $this->made['roles'])->delete();
        DB::table('settings')->where('key', 'qa_kept')->delete();
        Schema::dropIfExists('reports');
        parent::tearDown();
    }

    private function apply(string $file): void
    {
        (require base_path($file))->up();
    }

    /** @return list<string> */
    private function tables(): array
    {
        // not Schema::getTableListing(): on MySQL that reads the size of every table from information_schema, minutes on a shared server
        $tables = array_map(
            fn ($row) => (string) array_values((array) $row)[0],
            DB::connection()->getDriverName() === 'sqlite' ? DB::select("SELECT name FROM sqlite_master WHERE type = 'table'") : DB::select('SHOW TABLES'),
        );
        sort($tables);

        return $tables;
    }

    public function test_both_run_on_a_database_with_no_table_at_all_and_again(): void
    {
        $default = config('database.default');
        config(['database.connections.qa_nothing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('qa_nothing');

        try {
            DB::setDefaultConnection('qa_nothing');
            $this->assertSame([], $this->tables(), 'the scratch database is empty: not one table');

            foreach ([1, 2] as $_) {
                $this->apply(self::REPORTS);
                $this->apply(self::APPEARANCE);
            }

            $this->assertSame([], $this->tables(), 'they created nothing and needed nothing');
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('qa_nothing');
        }
    }

    public function test_with_the_tables_and_the_rows_they_remove_exactly_theirs_and_a_second_run_changes_nothing(): void
    {
        $this->assertFalse(Schema::hasTable('reports'), 'the test database has already been through the migration');
        Schema::create('reports', function ($table): void {
            $table->id();
        });
        DB::table('reports')->insert(['id' => 1]);

        $now = now();
        $menu = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'qa report users', 'icon' => 'fa-x', 'uri' => 'report_users', 'created_at' => $now, 'updated_at' => $now]);
        $this->made['menus'][] = $menu;
        $otherMenu = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'qa other', 'icon' => 'fa-x', 'uri' => 'qa-other-' . uniqid(), 'created_at' => $now, 'updated_at' => $now]);
        $this->made['menus'][] = $otherMenu;
        $role = (int) DB::table('admin_roles')->insertGetId(['name' => 'qa-retired', 'slug' => 'qa-retired-' . uniqid(), 'created_at' => $now, 'updated_at' => $now]);
        $this->made['roles'][] = $role;
        DB::table('admin_role_menu')->insert([['role_id' => $role, 'menu_id' => $menu], ['role_id' => $role, 'menu_id' => $otherMenu]]);
        $permission = (int) DB::table('admin_permissions')->insertGetId(['name' => 'qa report users', 'slug' => 'report-users', 'http_method' => '', 'http_path' => '', 'created_at' => $now, 'updated_at' => $now]);
        $this->made['permissions'][] = $permission;
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);

        DB::table('settings')->whereIn('key', ['app_palette', 'brand_primary', 'qa_kept'])->orWhere('key', 'like', 'brand\_region\_%')->delete();
        $picture = 'images/' . bin2hex(random_bytes(16)) . '.png';
        DB::table('settings')->insert([
            ['key' => 'app_palette', 'value' => 'ocean'],
            ['key' => 'brand_primary', 'value' => '#112233'],
            ['key' => 'brand_region_header', 'value' => json_encode(['type' => 'image', 'image' => $picture])],
            ['key' => 'qa_kept', 'value' => 'stays'],
        ]);

        $this->apply(self::REPORTS);
        $this->apply(self::APPEARANCE);

        $this->assertFalse(Schema::hasTable('reports'));
        $this->assertFalse(DB::table('admin_menu')->where('id', $menu)->exists(), 'the report_users menu row');
        $this->assertSame([], DB::table('admin_role_menu')->where('menu_id', $menu)->get()->all(), 'its role link');
        $this->assertTrue(DB::table('admin_menu')->where('id', $otherMenu)->exists(), 'another menu row stays');
        $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $otherMenu)->count());
        $this->assertFalse(DB::table('admin_permissions')->where('id', $permission)->exists(), 'the report-users permission');
        $this->assertSame(0, DB::table('admin_role_permissions')->where('permission_id', $permission)->count(), 'its grant');
        $this->assertSame(['qa_kept'], DB::table('settings')->whereIn('key', ['app_palette', 'brand_primary', 'brand_region_header', 'qa_kept'])->pluck('key')->all(), 'the retired rows go, an unrelated row stays');

        $after = [
            'tables' => $this->tables(),
            'menu' => DB::table('admin_menu')->count(),
            'role_menu' => DB::table('admin_role_menu')->count(),
            'permissions' => DB::table('admin_permissions')->count(),
            'grants' => DB::table('admin_role_permissions')->count(),
            'settings' => DB::table('settings')->orderBy('id')->pluck('value', 'key')->all(),
        ];

        $this->apply(self::REPORTS);
        $this->apply(self::APPEARANCE);

        $this->assertSame($after, [
            'tables' => $this->tables(),
            'menu' => DB::table('admin_menu')->count(),
            'role_menu' => DB::table('admin_role_menu')->count(),
            'permissions' => DB::table('admin_permissions')->count(),
            'grants' => DB::table('admin_role_permissions')->count(),
            'settings' => DB::table('settings')->orderBy('id')->pluck('value', 'key')->all(),
        ], 'a second run changes nothing');
    }
}
