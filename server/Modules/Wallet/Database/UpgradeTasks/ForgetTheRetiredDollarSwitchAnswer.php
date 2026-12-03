<?php

namespace Modules\Wallet\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Services\AppFeatureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CloseTheRetiredDollarWalletSwitch closed the app_features row 'wallet_dollars' through the query builder, which does not clear the cached
 * answer of that switch (Redis kept the old "open" for a server that ran it). That task has run already and is never edited: this follow-up
 * forgets the answer, once. It writes nothing to the table.
 */
class ForgetTheRetiredDollarSwitchAnswer implements FeatureUpgradeTask
{
    public function run(): int
    {
        if (! Schema::hasTable('app_features') || ! DB::table('app_features')->where('slug', 'wallet_dollars')->exists()) {
            return 0;
        }
        AppFeatureService::forgetStatus('wallet_dollars');

        return 1;
    }
}
