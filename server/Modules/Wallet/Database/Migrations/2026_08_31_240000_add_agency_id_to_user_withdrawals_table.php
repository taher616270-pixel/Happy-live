<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-31: the agency wallet (agency_wallets) withdraws through this
 * SAME table/flow as a personal withdrawal (WalletHelper::createWithdrawal +
 * the admin approve/reject screen) — not a parallel one. `agency_id` is the
 * only thing that tells the two apart: NULL is a personal withdrawal
 * (unchanged, existing rows stay NULL), non-NULL is a host agency's own
 * withdrawal and `user_id` stays the requester (the agency owner or its
 * requestManger) so the admin card and notification still resolve a person.
 *
 * Nullable + ON DELETE SET NULL, matching payment_withdraw_type_id's own
 * migration: a deleted agency never cascade-deletes a historical payout row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_withdrawals')) {
            return;
        }
        if (Schema::hasColumn('user_withdrawals', 'agency_id')) {
            return;
        }

        Schema::table('user_withdrawals', function (Blueprint $table) {
            // agencies.id is `int unsigned` (not bigint) — match its width or
            // the FK below fails with "Foreign key constraint is incorrectly
            // formed" (errno 150).
            $table->unsignedInteger('agency_id')->nullable()->after('user_id');
            if (Schema::hasTable('agencies')) {
                $table->foreign('agency_id')
                    ->references('id')->on('agencies')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('user_withdrawals')
            || !Schema::hasColumn('user_withdrawals', 'agency_id')) {
            return;
        }

        $hasForeign = collect(Schema::getForeignKeys('user_withdrawals'))
            ->contains(fn ($fk) => in_array('agency_id', $fk['columns'], true));

        Schema::table('user_withdrawals', function (Blueprint $table) use ($hasForeign) {
            if ($hasForeign) {
                $table->dropForeign(['agency_id']);
            }
            $table->dropColumn('agency_id');
        });
    }
};
