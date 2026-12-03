<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#100 review. Payout wallets count what the
 * company has paid out; CoreWalletsController::submitTransfer() subtracts when a
 * transfer lands on one and refuses to send from one - both keyed on
 * is_negative. Measured on all five servers: room_target was 0 on demo and
 * one client, invitation_code_wallet 0 everywhere, and there are no
 * core_wallet_transactions into or out of these wallets, so correcting the flag
 * moves no money.
 *
 * By name, flag only: balances and ids are untouched, and re-running changes
 * nothing. The list is App\Models\CoreWallet::PAYOUT_WALLETS, copied rather
 * than imported so the migration does not depend on application code.
 */
return new class extends Migration
{
    private const PAYOUT_WALLETS = ['invitation_code_wallet', 'room_target', 'room_cup_target'];

    public function up(): void
    {
        if (!Schema::hasTable('core_wallets')) {
            return;
        }

        DB::table('core_wallets')
            ->whereIn('name', self::PAYOUT_WALLETS)
            ->where('is_negative', '!=', 1)
            ->update(['is_negative' => 1, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Irreversible: the previous flags were wrong, and which rows held 0
        // is not recorded.
    }
};
