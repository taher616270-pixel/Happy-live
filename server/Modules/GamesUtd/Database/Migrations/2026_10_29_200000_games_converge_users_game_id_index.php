<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * users.game_id keeps its idx_users_game_id index (the base migration that adds it ran before the column existed).
 * Idempotent: a database that already has this end state (every server that ran the old base migrations) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'game_id') && ! $this->hasIndex('users', 'idx_users_game_id')) {
            DB::statement('ALTER TABLE `users` ADD INDEX `idx_users_game_id` (`game_id`)');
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
