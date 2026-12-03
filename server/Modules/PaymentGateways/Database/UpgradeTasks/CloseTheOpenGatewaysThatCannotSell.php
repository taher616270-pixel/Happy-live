<?php

namespace Modules\PaymentGateways\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\GatewayActivation;

/**
 * Owner 2026-11-08: a gateway that is open but cannot sell (no open coin package, or its keys or settings are not saved) is closed once,
 * in the upgrade that brings this. It needs the registry of the installed gateway add-ons (what each one requires), which a migration may
 * not use, so it runs here, after the migration 2026_11_09_100000 copied every gateway's (id, status) to f_payment_gateways__status_backup.
 *
 * Only the users' gateways that are open are looked at, and only one that is incomplete is closed (marked in the backup); the charging
 * agents' gateways are not touched. A second run finds nothing open and incomplete to close.
 */
class CloseTheOpenGatewaysThatCannotSell implements FeatureUpgradeTask
{
    public function run(): int
    {
        if (! Schema::hasTable('payment_coins') || ! Schema::hasColumn('payment_coins', 'status') || ! Schema::hasColumn('payment_coins', 'package_type') || ! Schema::hasTable('f_payment_gateways__status_backup')) {
            return 0;
        }

        $closed = 0;

        foreach (PaymentCoin::where('package_type', GatewayActivation::USERS)->where('status', 1)->get() as $gateway) {
            if (! GatewayActivation::incomplete($gateway)) {
                continue;
            }

            // a gateway made after the migration copied the table (a deploy that migrates first) has no row yet: its state before is kept first
            DB::table('f_payment_gateways__status_backup')->insertOrIgnore(['payment_coin_id' => $gateway->id, 'status' => (int) $gateway->status, 'closed_by_migration' => false, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payment_coins')->where('id', $gateway->id)->update(['status' => 0, 'updated_at' => now()]);
            DB::table('f_payment_gateways__status_backup')->where('payment_coin_id', $gateway->id)->update(['closed_by_migration' => true, 'updated_at' => now()]);
            $closed++;
        }

        return $closed;
    }
}
