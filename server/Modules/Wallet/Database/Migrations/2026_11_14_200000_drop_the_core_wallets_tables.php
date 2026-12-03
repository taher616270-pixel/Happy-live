<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-14: there is no such thing as the balance of a feature's wallet; a feature either made the app money or lost it, and that is read from the coin
 * ledger (the App Earnings page). The company wallets (core_wallets, with their transfer history core_wallet_transactions) were a side counter that nothing in the
 * ledger reads, with a screen to move coins between them by hand. Both tables go, with the screens and their menu rows and permissions.
 *
 * The backup of the database that every deploy takes first (DevOps) is the way back for the rows; nothing here keeps a copy. The children go first (the
 * transfer rows name the wallets). The menu rows and permission rows of the retired screens are removed with the roles bound to them (a row that is not
 * there is left alone, so a second run does nothing). Not reversible: `down` is empty.
 */
return new class extends Migration
{
    /** the screens that left the sidebar: the company wallets, their history, the balance correction page and the coin reports (a detail of the earnings page now) */
    private const MENU_URIS = ['core-wallets', 'core-wallet-transactions', 'users-settings', 'coin-reports'];

    /** the keys of the screens that are gone (browse-core-wallet-transactions stays: the profile's wallet tab and the dashboard's wallet log ask for it) */
    private const PERMISSIONS = ['browse-app-wallet', 'transfer-switch-app-wallet', 'browse-user-setting', 'create-user-setting'];

    public function up(): void
    {
        Schema::dropIfExists('core_wallet_transactions');
        Schema::dropIfExists('core_wallets');

        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')->whereIn('uri', self::MENU_URIS)->pluck('id');
            if ($ids->isNotEmpty()) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id');
            if ($ids->isNotEmpty()) {
                foreach (['admin_role_permissions', 'admin_user_permissions'] as $pivot) {
                    if (Schema::hasTable($pivot)) {
                        DB::table($pivot)->whereIn('permission_id', $ids)->delete();
                    }
                }
                DB::table('admin_permissions')->whereIn('id', $ids)->delete();
            }
        }
    }

    public function down(): void
    {
    }
};
