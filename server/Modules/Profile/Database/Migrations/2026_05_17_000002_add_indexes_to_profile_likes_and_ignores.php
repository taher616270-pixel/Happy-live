<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lookup indexes of the like/ignore tables (the user-query index migration of the platform held them before the tables moved here). */
return new class extends Migration
{
    private const INDEXES = [
        ['profile_user_ignores', 'idx_profile_ignores_lookup', ['ignore_user_id', 'user_id']],
        ['profile_user_likes', 'idx_profile_likes_lookup', ['liked_user_id', 'user_id']],
        ['profile_user_ignores', 'idx_profile_ignores_user_id', 'user_id'],
        ['profile_user_likes', 'idx_profile_likes_user_id', 'user_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $name, $columns]) {
            if (Schema::hasTable($table) && ! $this->indexExists($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $name]) {
            if (Schema::hasTable($table) && $this->indexExists($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $result = DB::select(
            'SELECT COUNT(*) as count FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [Schema::getConnection()->getDatabaseName(), $table, $index]
        );

        return $result[0]->count > 0;
    }
};
