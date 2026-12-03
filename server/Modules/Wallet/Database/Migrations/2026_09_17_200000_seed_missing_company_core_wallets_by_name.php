<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#100. Measured 2026-09-16: one client has no
 * app_wallet and no invitation_code_wallet, another has no app_wallet, and the ids
 * of the wallets that do exist differ from server to server.
 *
 * 2026_08_29_010000_seed_core_wallets inserts missing names too, but it is
 * already recorded as run on those servers and will never run there again.
 * This one is the same idea under a new name, over the union of every wallet
 * name the code, CoreWalletsSeeder and the earlier seed migrations know.
 *
 * By name only: nothing here assumes an id, and a row that exists - whatever
 * its id, balance or flag - is never touched. Missing rows start at zero.
 *
 * is_negative is set on insert because CoreWallet::credit() would otherwise
 * create the row lazily with the column default 0, and the panel transfer
 * (CoreWalletsController::submitTransfer) subtracts rather than adds when a
 * transfer lands on a payout wallet. The payout wallets are the ones
 * CoreWalletsSeeder and 2026_09_06_160000 mark negative.
 */
return new class extends Migration
{
    private const WALLETS = [
        'app_wallet'             => 0,
        'owner_wallet'           => 0,
    ];

    public function up(): void
    {
        if (!Schema::hasTable('core_wallets')) {
            return;
        }

        $existing = DB::table('core_wallets')->pluck('name')->all();
        $now = now();

        $rows = [];
        foreach (self::WALLETS as $name => $negative) {
            if (in_array($name, $existing, true)) {
                continue;
            }

            $rows[] = [
                'name'        => $name,
                'coins'       => 0,
                'is_negative' => $negative,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        if ($rows) {
            DB::table('core_wallets')->insert($rows);
        }
    }

    public function down(): void
    {
        // Deliberately irreversible, like 2026_08_29_010000: by the time this
        // is rolled back the rows may hold real balances.
    }
};
