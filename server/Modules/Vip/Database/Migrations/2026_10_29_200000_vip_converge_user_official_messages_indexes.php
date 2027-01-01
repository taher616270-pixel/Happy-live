<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * user_official_messages keeps only the indexes the base schema defines; the three single-column ones this feature's migration added are covered by idx_uom_* and were dropped by the old base migrations.
 * Idempotent: a database that already has this end state (every server that ran the old base migrations) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_official_messages')) {
            return;
        }

        foreach (['idx_user_official_messages_user_id' => 'idx_uom_user_created', 'idx_user_official_messages_official_message_id' => 'idx_uom_msg_user', 'idx_user_official_messages_created_at' => 'idx_uom_created_at'] as $redundant => $covering) {
            if ($this->hasIndex('user_official_messages', $redundant) && $this->hasIndex('user_official_messages', $covering)) {
                DB::statement("ALTER TABLE `user_official_messages` DROP INDEX `{$redundant}`");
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
