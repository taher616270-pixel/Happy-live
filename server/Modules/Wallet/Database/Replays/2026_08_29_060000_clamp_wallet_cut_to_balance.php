<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payout reconciliation set cut_amount to everything a
 * person was ever paid. Where the records show someone was paid MORE than they
 * earned (a historical over-payment predating this work), that made
 * cut_amount exceed balance and the spendable amount (balance - cut - pending)
 * go negative — seen on one client wallet (paid 101, earned 100 => -1).
 *
 * An over-payment is a past loss to the app, not a debt owed by the user, so
 * their spendable balance should read 0, never negative. This clamps cut_amount
 * so available can never be below zero, runs AFTER the reconcile migration, and
 * only ever lowers cut_amount — safe to re-run and a no-op where nothing is
 * negative (a reference install and one client were already clean).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users_wallets')) {
            return;
        }

        // Log the affected wallets first so the over-payments stay visible.
        $negatives = DB::table('users_wallets')
            ->whereRaw('balance - cut_amount - pending_amount < 0')
            ->get(['user_id', 'balance', 'cut_amount', 'pending_amount']);

        foreach ($negatives as $w) {
            \Log::warning('clamp_wallet_cut_to_balance: over-paid wallet clamped to zero available', [
                'user_id' => $w->user_id,
                'balance' => $w->balance,
                'cut_amount' => $w->cut_amount,
                'pending_amount' => $w->pending_amount,
            ]);
        }

        // available = balance - cut - pending >= 0  =>  cut <= balance - pending.
        DB::table('users_wallets')
            ->whereRaw('balance - cut_amount - pending_amount < 0')
            ->update(['cut_amount' => DB::raw('GREATEST(0, balance - pending_amount)'), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Deliberately irreversible: the pre-clamp value recorded a payout the
        // records cannot back, and restoring it would show a negative balance again.
    }
};
