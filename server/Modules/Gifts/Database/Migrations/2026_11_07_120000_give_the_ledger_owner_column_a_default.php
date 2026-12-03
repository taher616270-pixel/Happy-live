<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * gift_logs.roomowner_id is NOT NULL with no default. A send now names only the columns of its own place (the place registers which
 * column holds its id, see GiftPlaces), so a place that has no owner column to fill writes none, and the row needs the 0 the column
 * would otherwise be handed by name. A metadata-only change (no table rebuild, no data touched); a column that already has a default
 * is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gift_logs') || ! Schema::hasColumn('gift_logs', 'roomowner_id')) {
            return;
        }

        $column = DB::selectOne(
            'select column_default as column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
            ['gift_logs', 'roomowner_id'],
        );
        if ($column !== null && $column->column_default !== null) {
            return;
        }

        DB::statement('ALTER TABLE gift_logs ALTER COLUMN roomowner_id SET DEFAULT 0');
    }

    public function down(): void
    {
        // Left in place: sends that name no owner column rely on this default.
    }
};
