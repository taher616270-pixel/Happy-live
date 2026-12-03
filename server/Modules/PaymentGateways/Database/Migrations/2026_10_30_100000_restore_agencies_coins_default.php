<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2025_05_13 widened agencies.coins with `unsignedBigInteger('coins')->change()`, and a change() redeclares the whole column: the DEFAULT 0
 * that 2024_07_15 gave it was lost, so on a server installed from the migrations the column is `NOT NULL` with no default and every
 * insert of an agency that does not name `coins` (a host agency made from the app or the panel) fails with "Field 'coins' doesn't have a
 * default value". This puts the default back. A column that already has one (a server that kept it) is not touched, and no row changes.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'coins')) {
            return;
        }

        $column = DB::selectOne(
            'SELECT COLUMN_DEFAULT AS dflt, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['agencies', 'coins'],
        );
        if ($column === null || $column->dflt !== null || $column->nullable === 'YES') {
            return;
        }

        DB::statement('ALTER TABLE agencies MODIFY coins BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }

    public function down(): void
    {
        // the default is part of the column's definition: nothing to undo
    }
};
