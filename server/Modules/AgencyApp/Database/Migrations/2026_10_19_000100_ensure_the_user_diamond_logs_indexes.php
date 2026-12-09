<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The indexes of user_diamond_logs that base migrations 2026_04_28_100000 and 2026_05_10_130200 create when the table exists. (idx_udl_user_id is not here: a later migration dropped it as covered by idx_udl_user_created.)
 *
 * Idempotent: an index that is there is left alone, a table or column that is not there is skipped (ensure() below).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ensure('user_diamond_logs', 'idx_udl_created_at', ['created_at']);
        $this->ensure('user_diamond_logs', 'idx_udl_type', ['type']);
        $this->ensure('user_diamond_logs', 'idx_udl_user_created', ['user_id', 'created_at']);
    }

    public function down(): void
    {
        // nothing to undo: these are the indexes the schema has always had
    }

    /** creates the index unless the table or a column is missing or an index of that name exists (information_schema of this database) */
    private function ensure(string $table, string $name, array $columns): void
    {
        if (! Schema::hasTable($table) || $this->indexExists($table, $name)) {
            return;
        }
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }

        Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
    }

    private function indexExists(string $table, string $name): bool
    {
        return DB::selectOne(
            'SELECT 1 AS found FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $name]
        ) !== null;
    }
};
