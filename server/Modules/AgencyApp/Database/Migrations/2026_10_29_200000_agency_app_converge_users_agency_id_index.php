<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * users.agency_id keeps idx_users_agency_id and loses the idx_agency_id duplicate this feature's migration created (the base migration that dropped it now runs before the column exists).
 * Idempotent: a database that already has this end state (every server that ran the old base migrations) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'agency_id')) {
            if (! $this->hasIndex('users', 'idx_users_agency_id')) {
                DB::statement('ALTER TABLE `users` ADD INDEX `idx_users_agency_id` (`agency_id`)');
            }
            if ($this->hasIndex('users', 'idx_agency_id')) {
                DB::statement('ALTER TABLE `users` DROP INDEX `idx_agency_id`');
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
