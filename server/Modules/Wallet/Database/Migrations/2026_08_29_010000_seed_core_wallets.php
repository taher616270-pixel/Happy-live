<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-29: core_wallets was empty on a live install, and every writer
 * assumed its row already existed.
 *
 * The referral, room-cup and lucky-gift paths all run `UPDATE core_wallets ...
 * WHERE name = ...`, which matches nothing and reports success, so the app's
 * own share of those transactions was being dropped without a trace. The lucky
 * box path was worse: it read the row and dereferenced it, so it fataled.
 *
 * Seeds the named wallets at zero (since 2026-11-05 only the wallet's own and those of open features: a feature that is not installed does not get a wallet from here, it registers its own with PanelSlots core_wallet). Only inserts what is missing, so it is safe
 * to re-run and never disturbs a balance that already exists.
 */
return new class extends Migration
{
    private const WALLETS = [
        'app_wallet',
        'owner_wallet',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('core_wallets')) {
            return;
        }

        $existing = DB::table('core_wallets')->pluck('name')->all();
        $missing = array_diff(self::WALLETS, $existing);

        if (!$missing) {
            return;
        }

        $now = now();
        DB::table('core_wallets')->insert(array_map(fn($name) => [
            'name'       => $name,
            'coins'      => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values($missing)));
    }

    public function down(): void
    {
        // Deliberately irreversible: dropping these rows would silently break
        // every writer again, and any balance they hold by then is real money.
    }
};
