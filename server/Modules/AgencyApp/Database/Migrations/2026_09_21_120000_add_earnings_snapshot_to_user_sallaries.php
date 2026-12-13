<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freezes the exchange rate and the diamonds/hours/days split a salary row was
 * FIRST created with, so a later admin edit of
 * agency_target_diamonds_per_usd/hours/days/diamonds cannot reprice diamonds
 * a host already banked in an open window — the retroactive-repricing shape
 * behind incident #6 (unified-earnings-engine plan, step 2).
 *
 * NULL on every existing row, and left NULL forever on them:
 * HostEarningsService only WRITES these four columns at row creation
 * (never backfilled on an UPDATE), so a row that predates this migration
 * keeps reading the live rate/weights exactly as it always has. No value on
 * any existing row changes.
 *
 * Nullable, no default, no index: read by user_id-scoped lookups already
 * narrowed elsewhere, so this is a metadata-only ALTER on MySQL 8.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_sallaries') || Schema::hasColumn('user_sallaries', 'target_rate_diamonds_per_usd')) {
            return;
        }

        Schema::table('user_sallaries', function (Blueprint $table) {
            $table->decimal('target_rate_diamonds_per_usd', 20, 6)->nullable()->after('target_diamonds');
            $table->decimal('share_diamonds_percent', 8, 4)->nullable()->after('target_rate_diamonds_per_usd');
            $table->decimal('share_hours_percent', 8, 4)->nullable()->after('share_diamonds_percent');
            $table->decimal('share_days_percent', 8, 4)->nullable()->after('share_hours_percent');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('user_sallaries', 'target_rate_diamonds_per_usd')) {
            return;
        }

        Schema::table('user_sallaries', function (Blueprint $table) {
            $table->dropColumn([
                'target_rate_diamonds_per_usd',
                'share_diamonds_percent',
                'share_hours_percent',
                'share_days_percent',
            ]);
        });
    }
};
