<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "shipping super admin" position was cancelled by the owner (2026-11-05: "الغيه تماما"). Old installs still show its role and its
 * permissions in /admin/auth/roles and its rows in /admin/auth/menu. This removes ONLY what points to something gone:
 *
 *  - the permission rows of the position (slugs `<method>-shipping-super-admin-wallet` and every `<method>-shipping-super-admin*` account
 *    permission), with their role links and type tags;
 *  - the menu rows of its screens (uris shippingAdmin, shippingAdmin/wallet, shipping-super-admins, or a gate permission shipping-super-admin*), with their role links;
 *  - the role row `shipping_super_admin`, ONLY when no account holds it (admin_role_users). A role that is still held is kept and its
 *    count is written to the log, so a person decides.
 *
 * No balance, account, ledger row or setting is read or written. Idempotent. down() restores nothing (the position does not exist).
 */
return new class extends Migration
{
    private const SLUG_LIKE = '%-shipping-super-admin%';

    private const ROLE_SLUG = 'shipping_super_admin';

    private const MENU_URIS = ['shippingAdmin', 'shippingAdmin/wallet', 'shipping-super-admins'];

    public function up(): void
    {
        $this->dropPermissions();
        $this->dropMenu();
        $this->dropRole();

        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }

    public function down(): void
    {
    }

    private function dropPermissions(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }

        $ids = DB::table('admin_permissions')->where('slug', 'like', self::SLUG_LIKE)->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        foreach (['admin_role_permissions', 'permission_types'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        if (Schema::hasTable('admin_user_permissions')) {
            DB::table('admin_user_permissions')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
    }

    private function dropMenu(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $ids = DB::table('admin_menu')->where(fn ($q) => $q->whereIn('uri', self::MENU_URIS)->orWhere('permission', 'like', 'shipping-super-admin%'))->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('admin_role_menu')) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
        }
        DB::table('admin_menu')->whereIn('id', $ids)->delete();
    }

    private function dropRole(): void
    {
        if (! Schema::hasTable('admin_roles')) {
            return;
        }

        $roleId = DB::table('admin_roles')->where('slug', self::ROLE_SLUG)->value('id');
        if (! $roleId) {
            return;
        }

        $holders = Schema::hasTable('admin_role_users') ? DB::table('admin_role_users')->where('role_id', $roleId)->count() : 0;
        if ($holders > 0) {
            \Illuminate\Support\Facades\Log::warning("shipping_super_admin role kept: {$holders} account(s) still hold it");

            return;
        }

        foreach (['admin_role_permissions' => 'role_id', 'admin_role_menu' => 'role_id'] as $table => $column) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where($column, $roleId)->delete();
            }
        }
        DB::table('admin_roles')->where('id', $roleId)->delete();
    }
};
