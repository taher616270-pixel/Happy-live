<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The country settings are a tab of Account Settings now, not a leaf of the Users menu: the menu row of the old page
 * goes (with its role grants and the record of it). The page path itself stays and redirects to the tab; the permissions are the same.
 * Idempotent: a row that is not there is left alone. Not reversible (the feature's menu no longer lists the page).
 */
return new class extends Migration
{
    public function up(): void
    {
        $uri = 'profile/country-settings';
        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')->where('uri', $uri)->pluck('id');
            if ($ids->isNotEmpty()) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', $uri)->delete();
        }
    }

    public function down(): void
    {
    }
};
