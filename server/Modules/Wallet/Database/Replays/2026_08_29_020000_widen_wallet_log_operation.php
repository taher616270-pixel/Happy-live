<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wallet_logs.operation was an enum of three values while the
 * code writes eight.
 *
 * Anything outside the enum is rejected under strict mode, which is why every
 * withdrawal failed: POST /api/wallets/withdraw and the agency's request both
 * write 'withdrawal_pending' and both answered 500 for every user. The panel
 * also filters on 'cut', which was never an enum member either.
 *
 * A ledger's verb is a label, not a closed set the database should police —
 * `type` beside it is already a plain string. Widening keeps every existing row
 * exactly as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wallet_logs') || !Schema::hasColumn('wallet_logs', 'operation')) {
            return;
        }

        DB::statement("ALTER TABLE `wallet_logs` MODIFY `operation` VARCHAR(32) NOT NULL DEFAULT 'add'");
    }

    public function down(): void
    {
        // Deliberately irreversible: rows written since this migration hold
        // verbs the old enum cannot store, and narrowing would discard them.
    }
};
