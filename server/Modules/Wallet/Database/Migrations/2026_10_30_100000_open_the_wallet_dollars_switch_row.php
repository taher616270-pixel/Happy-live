<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;

/**
 * The dollar wallet's app switch is the app_features row 'wallet_dollars'. feature:install creates it (closed), but a server that had the dollar
 * record before it was a feature never ran feature:install, so it has no row. No row means open on both sides, but a missing row
 * cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed) is never touched, and running it again changes nothing.
 *
 * Only on a server where the module is already ON when `migrate` runs. feature:install runs this file while the module is still
 * off and creates the row CLOSED itself (the owner opens it with feature:open), so this stays out of that run.
 */
return new class extends Migration {
    public function up(): void
    {
        // the add-on module is gone (the dollar wallet is part of the wallet since 1.15.0): findOrFail would throw on a server that never ran this file
        if (! Module::has('WalletDollars') || ! Module::isEnabled('WalletDollars')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Wallet Dollars Feature',
            'slug' => 'wallet_dollars',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
