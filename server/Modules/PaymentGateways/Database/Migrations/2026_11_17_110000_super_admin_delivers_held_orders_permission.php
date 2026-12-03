<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The staff delivers a paid order that was kept pending because the balance was full: payment_gateways.deliver-held-orders. It is planted
 * (insert-if-missing) and granted to the super admin role ('administrator') ONLY; any other role gets it by hand from the panel.
 * Nothing else is touched; safe to run any number of times.
 */
return new class extends Migration
{
    private const SLUG = 'payment_gateways.deliver-held-orders';

    public function up(): void
    {
        foreach (['admin_permissions', 'admin_role_permissions', 'admin_roles'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        DB::table('admin_permissions')->updateOrInsert(
            ['slug' => self::SLUG],
            ['name' => 'Deliver paid orders held because the balance was full', 'category' => 'Payment gateways', 'created_at' => now(), 'updated_at' => now()]
        );
        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');
        foreach (DB::table('admin_roles')->where('slug', 'administrator')->pluck('id') as $roleId) {
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $id], ['created_at' => now(), 'updated_at' => now()]);
        }

        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }

    /** The permission and its grants stay: roles hold them now, and a rollback must not take a grant away. */
    public function down(): void
    {
    }
};
