<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_09_16_120000_restore_live_feature_tables rebuilds a table when its owner is installed and the table is missing. On a clean install the owner can run
 * its own drop first (the company wallets, 2026-11-14) and the restore then builds the table again, with no owner left to read or write it. These are the
 * tables of that restore that their owners retired; one that is empty goes. One that holds rows is never touched (the rows are logged by count and left for
 * the backup every deploy takes first). A second run finds nothing. Not reversible: down() is empty.
 */
return new class extends Migration
{
    public const RETIRED = ['core_wallet_transactions', 'game_sessions'];

    public function up(): void
    {
        foreach (self::RETIRED as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = DB::table($table)->count();
            if ($rows > 0) {
                Log::error('a retired table of the rooms restore still holds rows; it is left alone', ['table' => $table, 'rows' => $rows]);

                continue;
            }

            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
    }
};
