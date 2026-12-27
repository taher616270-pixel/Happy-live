<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-31: "لما مضيف يحقق تارجت والوكالة تاخد نسبتها، لازم الوكيل
 * يعرف كل دولار جه منين" — related_id alone (the achieved Target id, see
 * WalletHelper::addAllBalancesByDiffs) says WHICH target but not WHICH host.
 * agency_wallet_logs is brand new with no production rows yet, so widening it
 * now is a column add, not a backfill migration.
 *
 * Populated only on the type=agency_owner/operation=add commission credit
 * (AgencyWalletHelper::addBalance), where the crediting host's user_id is
 * always known and causally tied to that exact row (HostEarningsService writes
 * user_id/target_id/agency_sallary together in the same UserSallary update
 * that produces the diff — see the observer). Left null everywhere else
 * (payouts/reservations spend the pooled balance, not one host's credit).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agency_wallet_logs') || Schema::hasColumn('agency_wallet_logs', 'source_user_id')) {
            return;
        }

        Schema::table('agency_wallet_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('source_user_id')->nullable()->after('related_id');
            $table->index(['agency_id', 'source_user_id'], 'idx_agency_wallet_logs_agency_source_user');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('agency_wallet_logs', 'source_user_id')) {
            return;
        }

        Schema::table('agency_wallet_logs', function (Blueprint $table) {
            $table->dropIndex('idx_agency_wallet_logs_agency_source_user');
            $table->dropColumn('source_user_id');
        });
    }
};
