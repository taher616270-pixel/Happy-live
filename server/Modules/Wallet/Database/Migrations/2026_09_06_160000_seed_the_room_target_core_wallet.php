<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room Target's house wallet was never seeded. Room Cup's equivalent
 * (`room_cup_target`) was seeded by 2026_08_29_010000 only, with is_negative
 * left at 0; CoreWalletsSeeder did not list it. is_negative = 1 is the payout
 * flag: CoreWalletsController subtracts when a transfer lands on such a wallet
 * (and, since #100, refuses to send from one). Both flags are corrected by
 * 2026_09_17_220000_mark_payout_core_wallets_negative.
 *
 * RoomTargetService::claim() credits the row by name, so the first claim
 * would have created it with is_negative defaulted to 0: the wallet would
 * exist but be classified as the wrong kind.
 *
 * Inserts only when missing, so it never disturbs a balance that already
 * exists. `room_cup_target` is deliberately left alone: it is that feature's
 * historical row and this migration does not touch it.
 */
return new class extends Migration
{
    /**
     * 2026-11-05: Room Target's wallet is that feature's, registered with PanelSlots 'core_wallet' (payout) by the feature while it is installed;
     * the wallet no longer plants it. A row a server already has stays as it is.
     */
    public function up(): void
    {
    }

    public function down(): void
    {
        if (! Schema::hasTable('core_wallets')) {
            return;
        }

        DB::table('core_wallets')->where('name', 'room_target')->where('coins', 0)->delete();
    }
};
