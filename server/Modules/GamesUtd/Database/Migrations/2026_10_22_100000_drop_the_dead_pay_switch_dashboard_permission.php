<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Pay switch dashboard" (the Dashboard category's "charge games" gate) belonged to the old game-charge switch that is gone: no route,
 * controller, view or script checks the slug `pay-switch-dashboard` (grep over app/, Modules/, routes/, resources/, config/, the seeders
 * and the app), so a role holding it gains nothing. The base seeder no longer plants it; this removes the row a server already has,
 * by exact slug, with its type rows and role grants.
 */
return new class extends Migration
{
    private const SLUG = 'pay-switch-dashboard';

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }

        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');
        if ($id === null) {
            return;
        }

        if (Schema::hasTable('permission_types')) {
            DB::table('permission_types')->where('permission_id', $id)->delete();
        }
        if (Schema::hasTable('admin_role_permissions')) {
            DB::table('admin_role_permissions')->where('permission_id', $id)->delete();
        }
        DB::table('admin_permissions')->where('id', $id)->delete();
    }

    /** Not reversible: nothing checks the permission, so there is nothing for it to open. */
    public function down(): void
    {
    }
};
