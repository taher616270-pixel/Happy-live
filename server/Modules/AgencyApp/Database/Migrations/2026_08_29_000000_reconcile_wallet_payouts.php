<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-29: the wallet becomes the single store of a person's earnings.
 *
 * Until now the panel paid people by writing cut_amount on their monthly salary
 * rows, while the very same earnings sat spendable in users_wallets, which knew
 * nothing about those payouts. A wallet therefore overstated its balance by
 * exactly what had already been handed over — harmless only because the app's
 * withdrawal path was broken. Now that the path works, that gap has to be
 * closed before anyone can withdraw against money they were already paid.
 *
 * Rule: a wallet's cut_amount must account for every payout already recorded
 * against that person — their own salary rows, plus the rows of any agency they
 * own, because an agency's commission is credited to its owner's wallet.
 *
 * Only ever raises cut_amount, so re-running is a no-op and a payout recorded
 * after this migration is never clobbered.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users_wallets', 'user_sallaries', 'agency_sallaries', 'agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                return;
            }
        }

        $userPaid = DB::table('user_sallaries')
            ->selectRaw('user_id, COALESCE(SUM(cut_amount), 0) AS paid')
            ->groupBy('user_id')
            ->pluck('paid', 'user_id');

        $agencyPaid = DB::table('agency_sallaries')
            ->join('agencies', 'agencies.id', '=', 'agency_sallaries.agency_id')
            ->whereNotNull('agencies.app_owner_id')
            ->selectRaw('agencies.app_owner_id AS owner_id, COALESCE(SUM(agency_sallaries.cut_amount), 0) AS paid')
            ->groupBy('agencies.app_owner_id')
            ->pluck('paid', 'owner_id');

        DB::table('users_wallets')->orderBy('id')->chunkById(500, function ($wallets) use ($userPaid, $agencyPaid) {
            foreach ($wallets as $wallet) {
                $paid = (float) ($userPaid[$wallet->user_id] ?? 0)
                    + (float) ($agencyPaid[$wallet->user_id] ?? 0);

                if ($paid <= (float) $wallet->cut_amount) {
                    continue;
                }

                DB::table('users_wallets')
                    ->where('id', $wallet->id)
                    ->update(['cut_amount' => $paid, 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // Deliberately irreversible: the pre-migration cut_amount recorded fewer
        // payouts than actually happened, so restoring it would hand people back
        // money they have already been paid.
    }
};
