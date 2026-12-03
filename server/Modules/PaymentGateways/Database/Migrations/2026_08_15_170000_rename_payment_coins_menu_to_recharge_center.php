<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-15: rename the sidebar entry "Payment Coins" -> "Recharge
 * Center" so the menu renderer (admin_trans) picks the lang json translation
 * «مركز الشحن» instead of «كوينز الدفع».
 *
 * Title-only rename scoped by uri `payment-coins` (the user-package page;
 * the shipping-agency variant lives on its own uri and is untouched).
 * Idempotent: re-running is a no-op once renamed.
 */
return new class extends Migration
{
    private const URI = 'payment-coins';

    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        DB::table('admin_menu')
            ->where('uri', self::URI)
            ->update(['title' => 'Recharge Center', 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        DB::table('admin_menu')
            ->where('uri', self::URI)
            ->update(['title' => 'Payment Coins', 'updated_at' => now()]);
    }
};
