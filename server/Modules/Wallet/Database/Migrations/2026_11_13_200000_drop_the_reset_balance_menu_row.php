<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-13: a negative balance stays until the coming earnings cover it, so the "Negative Balance Fix" screen (uri reset-balance) is gone.
 * The sidebar row that pointed at it (and the roles bound to that row) goes too. Only the menu row: no balance, no permission row, no user data is touched.
 * Idempotent: a row that is not there is left alone. Not reversible (a menu repair).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }
        $ids = DB::table('admin_menu')->whereIn('uri', ['reset-balance', 'reset-salary'])->pluck('id');
        if ($ids->isNotEmpty()) {
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
            }
            DB::table('admin_menu')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
    }
};
