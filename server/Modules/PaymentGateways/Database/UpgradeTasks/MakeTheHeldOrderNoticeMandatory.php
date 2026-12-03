<?php

namespace Modules\PaymentGateways\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1.10.156 planted payment_gateways.held_order_delivered on the type wallet_recharge without `mandatory`; a type is mandatory only when every
 * event of it is, so the user could switch the recharge confirmation off. The planter never rewrites a row that exists, so the row planted by
 * that version is set once here (its text and every other column stay as the admin left them). A second run finds nothing to change.
 */
class MakeTheHeldOrderNoticeMandatory implements FeatureUpgradeTask
{
    public function run(): int
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'mandatory')) {
            return 0;
        }

        return DB::table('notification_templates')
            ->where('key', 'payment_gateways.held_order_delivered')
            ->where('feature_slug', 'payment_gateways')
            ->where('mandatory', false)
            ->update(['mandatory' => true]);
    }
}
