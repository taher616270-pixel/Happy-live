<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #419: the region and country portals' "Shipping Super Admin" screen is gated
 * by browse-/create-shipping-super-admin-accounts. A permission declared only in
 * PermissionTypeSeeder does not reach a deploy made without -Seed (the seeders
 * run on -Seed only) - that is exactly why #337's section was invisible on the
 * demo - so the gate, its region/country type tags and the grant to the two
 * position roles are planted here as well.
 *
 * Insert-if-missing and idempotent, shaped as PermissionTypeSeeder builds the
 * rows (name "Ucfirst method + spaced key", category = the section's own name),
 * so a later seeder run finds the same rows. Only the `region` and `country`
 * position roles are touched; ordinary staff roles are granted nothing here.
 * Nothing about the shipping super admin's own panel permissions is read or
 * written.
 */
return new class extends Migration
{
    /**
     * Every table up() and down() touch, checked as ONE set (a guard over part of
     * the write set is the bug it looks like a fix for - see
     * 2026_08_23_000000_seed_salaries_permission_gate.php).
     *
     * @var string[]
     */
    private const GUARDED_TABLES = [
        'admin_permissions',
        'permission_types',
        'admin_role_permissions',
        'admin_roles',
    ];

    private const KEY = 'shipping-super-admin-accounts';

    private const CATEGORY = 'Shipping Super Admin Accounts';

    private const METHODS = ['browse', 'create'];

    public function up(): void
    {
        // 2026-11-05: the position this screen managed was cancelled by the owner, so a fresh install plants nothing. A server that
        // already ran this keeps its rows (they gate nothing now); down() still removes them.
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $ids = DB::table('admin_permissions')
            ->whereIn('slug', array_map(fn ($m) => $m . '-' . self::KEY, self::METHODS))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();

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
     * Inlined from App\Traits\AdminTraits\HasPermissions::flushAllCachedPermissions()
     * so the migration has no App\ dependency (deploy-client.sh --migrate-first
     * ships migrations before the code that defines that trait).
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
