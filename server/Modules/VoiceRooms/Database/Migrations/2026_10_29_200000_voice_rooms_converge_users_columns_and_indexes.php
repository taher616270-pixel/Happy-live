<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * users.now_room_uid is bigint unsigned with its index, and the duplicate users indexes this feature's migrations created are dropped (the base migrations that did that now run before the feature's columns exist).
 * Idempotent: a database that already has this end state (every server that ran the old base migrations) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'now_room_uid')) {
            $type = strtolower((string) (DB::selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'now_room_uid'")->t ?? ''));
            if (! str_contains($type, 'bigint') || ! str_contains($type, 'unsigned')) {
                DB::statement('ALTER TABLE `users` MODIFY `now_room_uid` BIGINT UNSIGNED NULL DEFAULT 0');
            }
            if (! $this->hasIndex('users', 'idx_users_now_room_uid')) {
                DB::statement('ALTER TABLE `users` ADD INDEX `idx_users_now_room_uid` (`now_room_uid`)');
            }
        }

        foreach (['idx_user_location' => 'idx_users_lat_long', 'users_id_deleted_at_index' => 'idx_users_deleted_at'] as $duplicate => $kept) {
            if ($this->hasIndex('users', $duplicate) && $this->hasIndex('users', $kept)) {
                DB::statement("ALTER TABLE `users` DROP INDEX `{$duplicate}`");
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
