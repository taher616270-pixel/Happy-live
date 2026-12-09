<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The national-id pages behind /admin/recommendation-agencies (show, edit, update, create, store, destroy) are now gated by
 * `<action>-recommendation-agencies` (RecommendationAgencyController). These slugs were never declared anywhere, and the
 * seeders run only on a deploy made with -Seed, so without this the role editor would offer nothing to grant and only a
 * full admin could open the pages. Insert-if-missing and idempotent; granted to no role (identity data is an explicit grant).
 */
return new class extends Migration
{
    private const GUARDED_TABLES = ['admin_permissions', 'permission_types', 'admin_role_permissions'];

    private const CATEGORY = 'Recommendation Agencies';

    private const SLUGS = [
        'show-recommendation-agencies' => 'Show recommendation agencies',
        'edit-recommendation-agencies' => 'Edit recommendation agencies',
        'create-recommendation-agencies' => 'Create recommendation agencies',
        'delete-recommendation-agencies' => 'Delete recommendation agencies',
    ];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        foreach (self::SLUGS as $slug => $name) {
            DB::table('admin_permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'category' => self::CATEGORY, 'created_at' => now(), 'updated_at' => now()]
            );
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            DB::table('permission_types')->updateOrInsert(
                ['permission_id' => $id, 'type' => 'admin'],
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

        $ids = DB::table('admin_permissions')->whereIn('slug', array_keys(self::SLUGS))->pluck('id');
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

    /** Inlined so the migration has no App\ dependency (--migrate-first ships migrations before the code). */
    private function flushAdminPermissionCaches(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
