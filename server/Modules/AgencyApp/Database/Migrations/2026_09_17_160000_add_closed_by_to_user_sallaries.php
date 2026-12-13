<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WHY a salary row was closed (voice-room/meow-live-backend#116).
 *
 * is_finished = 1 has two meanings that pay differently:
 *   agency_change    the host left the agency. The window's diamonds stay in
 *                    the measure the engine scores (gift ledger, or the
 *                    per-agency monthly counter), so if the host comes back to
 *                    the same agency inside the same window, this row already
 *                    paid for them and must be reopened, not paid again beside.
 *   target_consumed  ProcessTargetDiamonds took the tier out of the monthly
 *                    counter. The next salary in that month is earned from new
 *                    diamonds and is paid in full.
 *
 * NULL on every existing row: a close written before this column cannot be
 * classified after the fact, and the engine treats it the way it always has
 * (see HostEarningsService::reopenableClosedRow).
 *
 * Nullable, no default, no index: the lookups that read it are already
 * narrowed by user_id, so this is a metadata-only ALTER on MySQL 8.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_sallaries') || Schema::hasColumn('user_sallaries', 'closed_by')) {
            return;
        }

        Schema::table('user_sallaries', function (Blueprint $table) {
            $table->string('closed_by', 20)->nullable()->after('is_finished');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_sallaries', 'closed_by')) {
            Schema::table('user_sallaries', function (Blueprint $table) {
                $table->dropColumn('closed_by');
            });
        }
    }
};
