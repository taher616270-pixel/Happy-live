<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The columns a send writes only where its place asks for attribution (the receiver's obtain, agency, both families, the unit price) are
 * NOT NULL with no default on a table built from the migrations, so a place that asks for none (a moment, a reel) failed with error 1364
 * on its first row. Each gets the default 0, as roomowner_id did (2026_11_07_120000). A metadata-only change (no rebuild, no data
 * touched); a column that is nullable or already has a default is left as it is.
 */
return new class extends Migration
{
    private const COLUMNS = ['receiver_obtain', 'total', 'agency_id', 'receiver_family_id', 'sender_family_id'];

    public function up(): void
    {
        if (! Schema::hasTable('gift_logs')) {
            return;
        }

        foreach (self::COLUMNS as $name) {
            if (! Schema::hasColumn('gift_logs', $name)) {
                continue;
            }
            $column = DB::selectOne(
                'select is_nullable as is_nullable, column_default as column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
                ['gift_logs', $name],
            );
            if ($column === null || $column->is_nullable === 'YES' || $column->column_default !== null) {
                continue;
            }

            DB::statement('ALTER TABLE gift_logs ALTER COLUMN `' . $name . '` SET DEFAULT 0');
        }
    }

    public function down(): void
    {
        // Left in place: sends that name no attribution rely on these defaults.
    }
};
