<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner audit 2026-08-23: the country/region/bd portals' earnings screen
 * (Portal\BdSalariesController + Portal\WalletController in all three
 * modules) declared `$permission_name = "browse-get-salary-bd"` — a full
 * slug used as a bare name, so MainController checked the nonsense slug
 * "browse-browse-get-salary-bd", which never existed. The page was
 * de-facto ungrantable to any role (same class of gap as the 2026-08-16
 * audit — see 2026_08_16_130000_seed_missing_admin_permission_gates.php).
 *
 * The controllers now declare permission_name = 'salaries' (real fix, this
 * commit). This migration plants the one missing gate row, same shape as
 * the 2026-08-16 migration: insert-if-missing, tag 'admin' (grantable to
 * any panel role, e.g. pm) + 'country' + 'region' (CountryRoleSeeder reads
 * this pivot to build the country/region position roles' permission set),
 * and auto-grant to pm (blanket policy for new gates, same precedent).
 *
 * The bd position role has no PermissionType/seeder pipeline (BD was never
 * wired into PermissionTypeSeeder) — its grant is a direct
 * admin_role_permissions row via Modules/Bd/Database/Seeders/BdRoleSeeder.php, added
 * in the same commit, not by this migration.
 *
 * PermissionTypeSeeder.php was updated in the same commit to carry the same
 * 'salaries' key so a fresh install reaches the identical end state.
 */
return new class extends Migration
{
    /**
     * Every table up() and down() touch, checked as ONE set.
     *
     * A guard over part of the write set is the bug it looks like a fix for:
     * 2026_08_16_130000 checked admin_permissions, wrote permission_types too,
     * and died half-applied where the second table was absent -- the gate row
     * landed, its type row did not (measured 2026-09-15). What this migration
     * cannot finish in full it must not start. A no-op wherever all of these
     * exist, which is every production database.
     *
     * @var string[]
     */
    private const GUARDED_TABLES = [
        'admin_permissions',
        'permission_types',
        'admin_role_permissions',
        'admin_roles',
    ];

    private const SLUG = 'browse-salaries';
    private const CATEGORY = 'Bds';

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        if (!Schema::hasTable('admin_permissions')) {
            return;
        }

        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');

        if (!$id) {
            $id = DB::table('admin_permissions')->insertGetId([
                'name'       => 'Browse salaries',
                'slug'       => self::SLUG,
                'category'   => self::CATEGORY,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['admin', 'country', 'region'] as $type) {
            DB::table('permission_types')->updateOrInsert(
                ['permission_id' => $id, 'type' => $type],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        $pmRoleId = DB::table('admin_roles')->where('slug', 'pm')->value('id');
        if ($pmRoleId) {
            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $pmRoleId, 'permission_id' => $id],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        $this->flushAdminPermissionCaches();
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        if (!Schema::hasTable('admin_permissions')) {
            return;
        }

        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');
        if (!$id) {
            return;
        }

        DB::table('admin_role_permissions')->where('permission_id', $id)->delete();
        DB::table('permission_types')->where('permission_id', $id)->delete();
        DB::table('admin_permissions')->where('id', $id)->delete();

        $this->flushAdminPermissionCaches();
    }

    private function tablesReady(): bool
    {
        foreach (self::GUARDED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * #208/#56: inlined from App\Traits\AdminTraits\HasPermissions::
     * flushAllCachedPermissions() so this migration has no App\ dependency —
     * deploy-client.sh's --migrate-first ships migrations before the code
     * that defines that trait arrives. Same three cache operations, same
     * afterCommit timing (a request reading between the flush and the
     * commit would otherwise re-cache the old set for the full TTL).
     */
    private function flushAdminPermissionCaches(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
