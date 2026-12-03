<?php

namespace Modules\Wallet\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Features\ModuleStatuses;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-10: the dollar wallet is part of the wallet. A server that had the add-on wallet_dollars switched on keeps two
 * leftovers that nothing reads: the app_features row 'wallet_dollars' (open) and the entry WalletDollars=true in modules_statuses.json for a
 * folder that is gone. Both are closed here, once, in the upgrade that brings the merge. The row is closed (never deleted) and only after the
 * migration 2026_11_10_100000 copied it to f_wallet__app_features_backup, which this marks. No dollar table is read or written.
 */
class CloseTheRetiredDollarWalletSwitch implements FeatureUpgradeTask
{
    public function run(): int
    {
        $done = 0;

        if (Schema::hasTable('app_features') && Schema::hasTable('f_wallet__app_features_backup')
            && DB::table('f_wallet__app_features_backup')->where('slug', 'wallet_dollars')->exists()) {
            $closed = DB::table('app_features')->where('slug', 'wallet_dollars')->where('status', '!=', 0)->update(['status' => 0, 'updated_at' => now()]);
            if ($closed > 0) {
                DB::table('f_wallet__app_features_backup')->where('slug', 'wallet_dollars')->update(['closed_by_upgrade' => true, 'updated_at' => now()]);
                $done += $closed;
            }
        }

        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        if (is_file($file)) {
            $statuses = new ModuleStatuses($file, base_path('Modules'));
            if (($statuses->all()['WalletDollars'] ?? false) === true) {
                $statuses->disable('WalletDollars');
                $done++;
            }
        }

        return $done;
    }
}
