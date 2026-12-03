<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * gift_logs.roomowner_obtain is NOT NULL with no default (the original migration built it so; 2025_08_14 widened it and kept that). The send
 * stopped writing it on 2026-09-04 (the owner kept the column and its history, not the calculation), so on a table built from the
 * migrations every ordinary room send dies on "Field 'roomowner_obtain' doesn't have a default value". Only a server whose column
 * happens to carry a default sends today. Give the column its 0: a metadata-only change (no table rebuild, no data touched), and a column
 * that already has a default is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gift_logs') || ! Schema::hasColumn('gift_logs', 'roomowner_obtain')) {
            return;
        }

        $column = DB::selectOne(
            'select column_default as column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
            ['gift_logs', 'roomowner_obtain'],
        );
        if ($column !== null && $column->column_default !== null) {
            return;
        }

        DB::statement('ALTER TABLE gift_logs ALTER COLUMN roomowner_obtain SET DEFAULT 0');
    }

    public function down(): void
    {
        // Left in place: the send writes no value here, a default is what keeps it working.
    }
};
