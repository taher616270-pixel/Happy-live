<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The platform admin charges a charge agency directly again (owner 2026-11-16), by a capability of its own: payment_gateways.add-coins-charge-agency.
 * It is planted (insert-if-missing) and granted to the super admin role ('administrator') ONLY. Any other role (a staff role, a bd, a country
 * assistant, the shipping super admin) is given it by hand from the panel: holding add-switch-coin-recharge (the country's sale down the chain) never
 * carries it. Nothing else is touched; safe to run any number of times.
 */
return new class extends Migration
{
    private const SLUG = 'payment_gateways.add-coins-charge-agency';

    private const FROM = 'add-switch-coin-recharge';

    public function up(): void
    {
        foreach (['admin_permissions', 'permission_types', 'admin_role_permissions', 'admin_roles'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        $from = DB::table('admin_permissions')->where('slug', self::FROM)->first();
        DB::table('admin_permissions')->updateOrInsert(
            ['slug' => self::SLUG],
            ['name' => 'Charge a charge agency directly', 'category' => $from->category ?? 'Charging Agencies', 'created_at' => now(), 'updated_at' => now()]
        );
        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');
        if ($from !== null) {
            // the panel types that may hold it: those of the sale permission, never a region or a country position
            $types = DB::table('permission_types')->where('permission_id', $from->id)->whereNotIn('type', ['region', 'sub_region', 'country', 'sub_country'])->pluck('type');
            foreach ($types as $type) {
                DB::table('permission_types')->updateOrInsert(['permission_id' => $id, 'type' => $type], ['created_at' => now(), 'updated_at' => now()]);
            }
        }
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
