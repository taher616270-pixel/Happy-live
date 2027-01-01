<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The colours of a VIP level's screens come from the server with the level (the panel edits them), not from the app:
 * the page background and the two golds (text/price and the buy button's light stop).
 * The values seeded here are the ones the app used to carry for each level, so nothing changes on screen.
 * The first version of this file also added a colour for the bottom bar; nothing ever painted it, so it is gone from here. A server that
 * ran that version keeps the unused column: it is not read or written by anything, and it is not dropped by a migration.
 * A column is added only when missing, a level that already has a colour keeps it, and rows are only ever filled, never overwritten.
 */
return new class extends Migration
{
    private const COLUMNS = ['bg_color', 'gold_color', 'gold_light_color'];

    private const BACKGROUNDS = ['#082E0A', '#091A2D', '#1C092D', '#2A061E', '#2C0809', '#000000', '#000000', '#000000'];

    public function up(): void
    {
        if (! Schema::hasTable('o_vips')) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('o_vips', $column)) {
                DB::statement("ALTER TABLE `o_vips` ADD COLUMN `{$column}` VARCHAR(9) NULL, ALGORITHM=INSTANT");
            }
        }

        foreach (DB::table('o_vips')->orderBy('level')->orderBy('id')->get(['id', 'level']) as $row) {
            $level = (int) $row->level;
            $background = self::BACKGROUNDS[$level <= 0 ? 1 : min($level, count(self::BACKGROUNDS)) - 1];

            foreach (['bg_color' => $background, 'gold_color' => '#FDD54C', 'gold_light_color' => '#FDF1AE'] as $column => $value) {
                DB::table('o_vips')->where('id', $row->id)->whereNull($column)->update([$column => $value]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('o_vips', $column)) {
                DB::statement("ALTER TABLE `o_vips` DROP COLUMN `{$column}`");
            }
        }
    }
};
