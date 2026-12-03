<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * rooms.type is `audio` unless a row says otherwise: 2025_09_07_120332 turned it into a VARCHAR(20) with ->change() and no default, which dropped the 'audio' one
 * (a room made without a type, such as the region's and the country's create form, failed with "Field 'type' doesn't have a default").
 * Idempotent: a database that still has the default (or no rooms table) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rooms') || ! Schema::hasColumn('rooms', 'type')) {
            return;
        }
        $column = DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'type'");
        if ($column !== null && $column->d === null) {
            DB::statement("ALTER TABLE `rooms` MODIFY `type` VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'audio'");
        }
    }

    public function down(): void
    {
        // nothing: the default is the rooms' own, the earlier migration did not mean to drop it
    }
};
