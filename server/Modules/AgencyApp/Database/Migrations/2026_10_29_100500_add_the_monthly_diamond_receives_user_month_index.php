<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The covering index on monthly_diamond_receives (user_id, month, year, monthly_diamond_received) that serves the agency members
 * query. The rooms feature's 2026_05_25_000001 added it on every server that had both; a wallet installed on its own got none.
 * Added here when missing; a no-op wherever it is there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monthly_diamond_receives')
            || DB::select('SHOW INDEX FROM `monthly_diamond_receives` WHERE Key_name = ?', ['idx_mdr_user_month_year_amount']) !== []) {
            return;
        }

        Schema::table('monthly_diamond_receives', function (Blueprint $table) {
            $table->index(['user_id', 'month', 'year', 'monthly_diamond_received'], 'idx_mdr_user_month_year_amount');
        });
    }

    /** Deliberately empty: the index may predate this migration (the rooms' 2026_05_25_000001), so it is not dropped here. */
    public function down(): void
    {
    }
};
