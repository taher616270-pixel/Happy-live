<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * On a fresh install, at this point in migration history
 * `room_visitors_room_id_index` is the ONLY index covering room_id, which is
 * also the FK column referencing rooms.id. Dropping the sole index backing
 * an FK is rejected by InnoDB/MariaDB with error 1553 ("needed in a foreign
 * key constraint") — a replacement index isn't added until
 * 2026_05_17_120001_add_all_foreign_key_indexes.php, ~10 months later.
 * Guarded to only drop when another index already covers room_id as its
 * leading column; otherwise this is a no-op, matching what actually
 * happened on the demo/client databases (the index is still present there
 * today). Editing this already-executed migration does not re-run it on
 * databases where it's already recorded as applied — this only affects
 * migrate-from-scratch.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->hasIndex('room_visitors', 'room_visitors_room_id_index')
            && $this->hasAlternateLeadingIndex('room_visitors', 'room_id', 'room_visitors_room_id_index')
        ) {
            Schema::table('room_visitors', function (Blueprint $table) {
                $table->dropIndex('room_visitors_room_id_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!$this->hasIndex('room_visitors', 'room_visitors_room_id_index')) {
            Schema::table('room_visitors', function (Blueprint $table) {
                $table->index('room_id', 'room_visitors_room_id_index');
            });
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        $indexes = DB::select(
            'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $indexName]
        );
        return !empty($indexes);
    }

    private function hasAlternateLeadingIndex(string $table, string $column, string $excludeIndexName): bool
    {
        $indexes = DB::select(
            'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND SEQ_IN_INDEX = 1
               AND COLUMN_NAME = ? AND INDEX_NAME != ?',
            [$table, $column, $excludeIndexName]
        );
        return !empty($indexes);
    }
};
