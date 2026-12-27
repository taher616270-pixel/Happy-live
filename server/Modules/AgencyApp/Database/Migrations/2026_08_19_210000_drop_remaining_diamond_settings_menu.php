<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-19: the standalone "Remaining Diamond Settings" admin page was
 * superseded by the "Excess Diamonds Over Target" section inside Agency
 * Settings (same settings keys: remaining_diamonds_action + remaining_diamonds,
 * now with the enable switch the old page never exposed). The page, its
 * controller, and its view are deleted; the old URI 301-redirects to
 * agency-settings. This removes its sidebar leaf, role-menu bindings, and the
 * orphaned permission gates from already-rebuilt installs. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')
                ->where('uri', 'remaining-diamond-settings')
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $permissionIds = DB::table('admin_permissions')
                ->whereIn('slug', ['browse-remaining-diamond-setting', 'edit-remaining-diamond-setting'])
                ->pluck('id');

            if ($permissionIds->isNotEmpty()) {
                if (Schema::hasTable('admin_role_permissions')) {
                    DB::table('admin_role_permissions')->whereIn('permission_id', $permissionIds)->delete();
                }
                DB::table('admin_permissions')->whereIn('id', $permissionIds)->delete();
            }
        }
    }

    public function down(): void
    {
        // The page is gone from the codebase; recreating its menu row would
        // point at a redirect. Nothing to restore.
    }
};