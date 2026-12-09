<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * users.exchange_diamonds is a whole-number bigint (the base migration that converted it ran before the column existed).
 * Idempotent: a database that already has this end state (every server that ran the old base migrations) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'exchange_diamonds')) {
            $type = strtolower((string) (DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'exchange_diamonds'")->t ?? ''));
            if ($type !== 'bigint') {
                DB::statement('ALTER TABLE `users` MODIFY `exchange_diamonds` BIGINT NOT NULL DEFAULT 0');
            }
        }
    }

    public function down(): void
    {
        // nothing: the end state is what the old base migrations left; the feature's own migrations undo their part
    }

    private function hasIndex(string $table, string $name): bool
    {
        return DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$name]) !== [];
    }
};
