<?php

namespace Modules\Mall\Tests\Support;

use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;

/**
 * The store sells for coins through the wallet feature (wallet.* calls) and refuses to sell without it. A test that buys or sends a ware
 * runs against the real wallet: it must be installed, and its switch (app_features.wallet) is opened here, as `feature:install` leaves it opened
 * by the admin. Without the wallet module the test says so (a skip) - it is never counted as a pass.
 */
trait OpensTheWallet
{
    protected function openTheWallet(): void
    {
        if (! (Module::has('Wallet') && Module::isEnabled('Wallet'))) {
            $this->markTestSkipped('needs the Wallet feature installed: the store sells through it');
        }

        DB::table('app_features')->updateOrInsert(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 1]);
        FeatureSwitch::flush();
    }
}
