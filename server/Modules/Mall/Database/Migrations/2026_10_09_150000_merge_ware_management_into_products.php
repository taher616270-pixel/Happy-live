<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#714: "Wares" (/admin/wares) and "Ware Management" (/admin/ware-management) were two screens
 * over the same `wares` table. One screen is left, "Products" on /admin/wares; the old URLs redirect to it.
 *
 * - Whoever could open the old screen (a *-store permission) is given the same verb on the screen that is left (*-wares),
 *   for roles and for single admins, only where both permission rows exist. Nothing is revoked: the store-types and
 *   special-id-categories screens are still gated by the *-store permissions.
 * - The "Ware Management" sidebar row is removed (a role that had it keeps the way in through the "Products" row), and the
 *   "Wares" row is retitled "Products".
 *
 * Idempotent: every grant is existence-checked, a row already gone or already renamed is left alone.
 * down() renames the row back; the removed row and the extra grants are not restored.
 */
return new class extends Migration
{
    private const VERBS = ['browse', 'create', 'edit', 'delete', 'show'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }

        $granted = $this->grantWaresWhereStoreIsHeld();
        $this->mergeMenu();

        if ($granted > 0) {
            // Admin::flushAllCachedPermissions() inlined: --migrate-first ships migrations BEFORE the code.
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_menu')) {
            DB::table('admin_menu')->where('uri', 'wares')->where('title', 'Products')->update(['title' => 'Wares']);
        }
    }

    private function grantWaresWhereStoreIsHeld(): int
    {
        $granted = 0;

        foreach (self::VERBS as $verb) {
            $storeId = DB::table('admin_permissions')->where('slug', $verb . '-store')->value('id');
            $waresId = DB::table('admin_permissions')->where('slug', $verb . '-wares')->value('id');
            if (! $storeId || ! $waresId) {
                continue;
            }

            foreach ([['admin_role_permissions', 'role_id'], ['admin_user_permissions', 'user_id']] as [$pivot, $owner]) {
                if (! Schema::hasTable($pivot)) {
                    continue;
                }

                foreach (DB::table($pivot)->where('permission_id', $storeId)->pluck($owner) as $ownerId) {
                    $keys = [$owner => $ownerId, 'permission_id' => $waresId];
                    if (DB::table($pivot)->where($keys)->exists()) {
                        continue;
                    }
                    DB::table($pivot)->insert($keys + ['created_at' => now(), 'updated_at' => now()]);
                    $granted++;
                }
            }
        }

        return $granted;
    }

    private function mergeMenu(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        DB::table('admin_menu')->where('uri', 'wares')->where('title', 'Wares')->update(['title' => 'Products', 'updated_at' => now()]);

        $oldIds = DB::table('admin_menu')->where('uri', 'ware-management')->pluck('id');
        if ($oldIds->isEmpty()) {
            return;
        }

        if (Schema::hasTable('admin_role_menu')) {
            $keepId = DB::table('admin_menu')->where('uri', 'wares')->value('id');
            if ($keepId) {
                foreach (DB::table('admin_role_menu')->whereIn('menu_id', $oldIds)->pluck('role_id') as $roleId) {
                    $keys = ['role_id' => $roleId, 'menu_id' => $keepId];
                    if (! DB::table('admin_role_menu')->where($keys)->exists()) {
                        DB::table('admin_role_menu')->insert($keys + ['created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
            DB::table('admin_role_menu')->whereIn('menu_id', $oldIds)->delete();
        }

        DB::table('admin_menu')->whereIn('id', $oldIds)->delete();
    }
};
