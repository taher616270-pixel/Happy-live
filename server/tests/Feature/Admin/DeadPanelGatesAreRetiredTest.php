<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * Owner decision 2026-11-13: the 35 permission rows no screen checks (Meow upgrade rehearsal, Q2) are retired. The migration keeps each row, its types
 * and every grant of it in `<table>_dead_gates_backup_20261113`, then takes them; the exact slugs also stand in PermissionTypeSeeder::RETIRED_SLUGS.
 * A live gate whose name looks like one of them (`custom-pages`, `black-lists`) is never touched.
 */
final class DeadPanelGatesAreRetiredTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const FILE = __DIR__ . '/../../../database/migrations/2026_11_13_130000_retire_the_dead_panel_gates.php';

    private const SUFFIX = '_dead_gates_backup_20261113';

    private const TABLES = ['admin_permissions', 'permission_types', 'admin_role_permissions', 'admin_user_permissions'];

    private const DECOYS = ['browse-custom-pages', 'edit-custom-pages', 'browse-black-lists', 'browse-chat-statistics', 'browse-chat-stats', 'create-chat-setting', 'browse-complaint', 'browse-moment-setting'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    /** a test commits what it plants: each one starts and ends with none of these rows and none of their backup */
    private function clean(): void
    {
        foreach (array_merge(self::TABLES, ['feature_panel_rows']) as $table) {
            Schema::dropIfExists($table . self::SUFFIX);
        }
        DB::table('feature_panel_rows')->where('feature_slug', 'zz_dead_gates')->delete();
        $ids = DB::table('admin_permissions')->whereIn('slug', array_merge($this->slugs(), self::DECOYS))->pluck('id')->all();
        foreach (['permission_types', 'admin_role_permissions', 'admin_user_permissions'] as $table) {
            DB::table($table)->whereIn('permission_id', $ids)->delete();
        }
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
    }

    /** @return list<string> */
    private function slugs(): array
    {
        return (new \ReflectionClass(require self::FILE))->getReflectionConstant('SLUGS')->getValue();
    }

    private function migration(): object
    {
        return require self::FILE;
    }

    /** @return list<int> the ids */
    private function plant(array $slugs): array
    {
        $role = (int) DB::table('admin_roles')->min('id');
        $user = (int) DB::table('admin_users')->min('id');
        $ids = [];
        foreach ($slugs as $slug) {
            $id = (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'category' => 'zz dead gate', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('permission_types')->insert(['permission_id' => $id, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $user, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = $id;
        }

        return $ids;
    }

    private function rows(string $table, array $slugs): int
    {
        if ($table === 'admin_permissions') {
            return DB::table($table)->whereIn('slug', $slugs)->count();
        }

        return DB::table($table)->whereIn('permission_id', DB::table('admin_permissions')->whereIn('slug', $slugs)->select('id'))->count();
    }

    public function test_the_list_is_the_35_exact_slugs_and_the_seeder_does_not_delete_any_of_them(): void
    {
        $slugs = $this->slugs();

        $this->assertCount(35, $slugs);
        $this->assertCount(35, array_unique($slugs));
        $this->assertSame([], array_values(array_intersect($slugs, PermissionTypeSeeder::RETIRED_SLUGS)), 'only the migration takes them: it keeps their grants first');
        $this->assertSame([], array_values(array_intersect(self::DECOYS, $slugs)), 'a live gate with a look-alike name is not on the list');
    }

    public function test_the_35_go_with_their_types_and_grants_and_the_backup_holds_every_one(): void
    {
        $slugs = $this->slugs();
        $ids = $this->plant($slugs);
        $decoys = $this->plant(self::DECOYS);
        $liveBefore = DB::table('admin_permissions')->whereNotIn('slug', $slugs)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $grantsBefore = DB::table('admin_role_permissions')->whereNotIn('permission_id', $ids)->count();

        $this->migration()->up();

        foreach (self::TABLES as $table) {
            $this->assertSame(0, $this->rows($table, $slugs), "{$table}: none of the 35 is left");
        }
        $this->assertSame(35, DB::table('admin_permissions' . self::SUFFIX)->whereIn('slug', $slugs)->count());
        $this->assertSame(35, DB::table('permission_types' . self::SUFFIX)->whereIn('permission_id', $ids)->count());
        $this->assertSame(35, DB::table('admin_role_permissions' . self::SUFFIX)->whereIn('permission_id', $ids)->count(), 'every role grant is in the backup');
        $this->assertSame(35, DB::table('admin_user_permissions' . self::SUFFIX)->whereIn('permission_id', $ids)->count(), 'every account grant is in the backup');

        $this->assertSame($liveBefore, DB::table('admin_permissions')->whereNotIn('slug', $slugs)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'no other permission row changed');
        $this->assertSame($grantsBefore, DB::table('admin_role_permissions')->whereNotIn('permission_id', $ids)->count(), 'no live grant went');
        foreach ($decoys as $id) {
            $this->assertTrue(DB::table('admin_permissions')->where('id', $id)->exists());
            $this->assertSame(1, DB::table('permission_types')->where('permission_id', $id)->count());
            $this->assertSame(1, DB::table('admin_role_permissions')->where('permission_id', $id)->count());
            $this->assertSame(1, DB::table('admin_user_permissions')->where('permission_id', $id)->count());
        }
    }

    /** the rows that record a permission as a feature's own (what an install of that feature leaves) */
    private function recordAsFeatureOwn(array $slugs, string $kind = 'permission'): void
    {
        foreach ($slugs as $slug) {
            DB::table('feature_panel_rows')->insert(['feature_slug' => 'zz_dead_gates', 'kind' => $kind, 'ref_key' => $slug, 'ref_id' => null, 'created_at' => now()]);
        }
    }

    public function test_the_panel_rows_that_record_them_are_kept_in_the_backup_and_come_back_with_down(): void
    {
        $slugs = $this->slugs();
        $this->plant($slugs);
        $this->recordAsFeatureOwn($slugs);
        $this->recordAsFeatureOwn(['browse-chat-stats', 'browse-custom-pages']);
        $this->recordAsFeatureOwn([$slugs[0]], 'menu');
        $mine = fn () => DB::table('feature_panel_rows')->where('feature_slug', 'zz_dead_gates');

        $this->migration()->up();

        $this->assertSame(0, $mine()->where('kind', 'permission')->whereIn('ref_key', $slugs)->count(), 'none of the 35 is recorded as a feature\'s permission any more');
        $this->assertSame(35, DB::table('feature_panel_rows' . self::SUFFIX)->where('feature_slug', 'zz_dead_gates')->count(), 'every record is in the backup');
        $this->assertSame(3, $mine()->count(), 'a live permission record and a menu record of the same key stay');

        $this->migration()->down();

        $this->assertSame(35, $mine()->where('kind', 'permission')->whereIn('ref_key', $slugs)->count(), 'down() puts the records back');
    }

    public function test_a_record_left_without_its_permission_row_is_still_kept_and_removed(): void
    {
        $slugs = $this->slugs();
        $this->recordAsFeatureOwn($slugs);

        $this->migration()->up();

        $this->assertSame(0, DB::table('feature_panel_rows')->where('feature_slug', 'zz_dead_gates')->count());
        $this->assertSame(35, DB::table('feature_panel_rows' . self::SUFFIX)->where('feature_slug', 'zz_dead_gates')->count());
    }

    public function test_a_second_run_changes_nothing_and_keeps_the_backup_once(): void
    {
        $this->plant($this->slugs());
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(35, DB::table('admin_permissions' . self::SUFFIX)->count());
        $this->assertSame(35, DB::table('admin_role_permissions' . self::SUFFIX)->count());
    }

    public function test_up_after_a_down_does_not_keep_a_row_twice_in_the_backup(): void
    {
        $this->plant($this->slugs());
        $this->migration()->up();
        $this->migration()->down();

        $this->migration()->up();

        $this->assertSame(35, DB::table('admin_permissions' . self::SUFFIX)->count());
        $this->assertSame(35, DB::table('admin_role_permissions' . self::SUFFIX)->count());
        $this->assertSame(35, DB::table('admin_user_permissions' . self::SUFFIX)->count());
    }

    public function test_down_puts_the_rows_and_their_grants_back(): void
    {
        $slugs = $this->slugs();
        $this->plant($slugs);
        $this->migration()->up();
        $this->assertSame(0, $this->rows('admin_permissions', $slugs));

        $this->migration()->down();

        foreach (self::TABLES as $table) {
            $this->assertSame(35, $this->rows($table, $slugs), $table);
        }
    }

    public function test_the_seeder_run_before_the_migration_deletes_nothing_and_the_migration_then_backs_up_every_grant(): void
    {
        $slugs = $this->slugs();
        $ids = $this->plant($slugs);

        (new PermissionTypeSeeder())->run();

        $this->assertSame(35, DB::table('admin_permissions')->whereIn('id', $ids)->count(), 'the seeder took no row');
        $this->assertSame(35, DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->count(), 'and no role grant');
        $this->assertSame(35, DB::table('admin_user_permissions')->whereIn('permission_id', $ids)->count(), 'and no account grant');
        $this->assertFalse(Schema::hasTable('admin_permissions' . self::SUFFIX));

        $this->migration()->up();

        $this->assertSame(35, DB::table('admin_role_permissions' . self::SUFFIX)->whereIn('permission_id', $ids)->count(), 'the migration still finds every grant to keep');
        $this->assertSame(35, DB::table('admin_user_permissions' . self::SUFFIX)->whereIn('permission_id', $ids)->count());
    }

    public function test_the_seeder_does_not_plant_one_of_them_again(): void
    {
        $slugs = $this->slugs();
        $this->plant($slugs);
        $this->migration()->up();

        (new PermissionTypeSeeder())->run();

        $this->assertSame(0, DB::table('admin_permissions')->whereIn('slug', $slugs)->count());
    }

    public function test_a_server_that_holds_none_of_them_gets_no_backup_table(): void
    {
        $this->migration()->up();

        $this->assertFalse(Schema::hasTable('admin_permissions' . self::SUFFIX));
    }
}
