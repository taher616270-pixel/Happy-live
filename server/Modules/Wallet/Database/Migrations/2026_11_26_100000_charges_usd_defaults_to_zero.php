<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `charges.usd` was `integer default 0` (2023_10_09_091339); 2024_05_29_073504 changed it with Schema::change() without a default, which dropped the default,
 * and 2026_09_29_090000 kept that (it copies the column's own default). A charge written without `usd` then fails in strict mode (1364). The default 0
 * comes back; type, nullability and every stored value are untouched (SET DEFAULT is a change of the column definition, not of any row). A second run does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charges') || ! Schema::hasColumn('charges', 'usd')) {
            return;
        }

        $info = DB::selectOne(
            'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['charges', 'usd']
        );
        if ($info === null || $info->IS_NULLABLE === 'YES' || $info->COLUMN_DEFAULT !== null) {
            return;
        }

        DB::statement('ALTER TABLE `charges` ALTER COLUMN `usd` SET DEFAULT 0');
    }

    public function down(): void
    {
        // nothing: a default is never taken away again (a charge without a price is a free one, not an error)
    }
};
