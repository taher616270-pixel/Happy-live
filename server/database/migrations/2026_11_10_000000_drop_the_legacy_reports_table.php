<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The old user-abuse reports page (menu uri report_users, permission report-users) and its table `reports` are gone; no feature reads that
     * table (the moments, rooms, live and chat reports have their own). The table, the menu row (with its panel-row record and role links) and the
     * permission (with its grants) are removed, on the owner's word that the old reports are not needed - no copy is kept. Exact names only.
     * Safe to run twice.
     */
    private const MENU_URI = 'report_users';

    private const PERMISSION = 'report-users';

    public function up(): void
    {
        Schema::dropIfExists('reports');

        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')->where('uri', self::MENU_URI)->pluck('id')->all();
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                if (Schema::hasTable('feature_panel_rows')) {
                    DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', self::MENU_URI)->delete();
                    DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_permissions')->where('slug', self::PERMISSION)->pluck('id')->all();
            if ($ids !== []) {
                foreach (['admin_role_permissions', 'admin_user_permissions'] as $pivot) {
                    if (Schema::hasTable($pivot)) {
                        DB::table($pivot)->whereIn('permission_id', $ids)->delete();
                    }
                }
                DB::table('admin_permissions')->whereIn('id', $ids)->delete();
            }
        }
    }

    /** No way back: the data is deliberately not kept. */
    public function down(): void
    {
    }
};
