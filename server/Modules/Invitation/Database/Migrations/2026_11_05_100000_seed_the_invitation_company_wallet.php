<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The invitation's company wallet (core_wallets.invitation_code_wallet) is the feature's own: the wallet no longer plants it (each feature adds its
 * own company wallet). Created here at zero, as a payout wallet (is_negative = 1: it counts what the company paid out), when the server has none.
 * Insert-if-missing: a row that exists, with any balance and either flag, is never touched.
 */
return new class extends Migration {
    private const NAME = 'invitation_code_wallet';

    public function up(): void
    {
        if (! Schema::hasTable('core_wallets') || DB::table('core_wallets')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::table('core_wallets')->insert([
            'name' => self::NAME,
            'coins' => 0,
            'is_negative' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row may hold the company's real balance
    }
};
