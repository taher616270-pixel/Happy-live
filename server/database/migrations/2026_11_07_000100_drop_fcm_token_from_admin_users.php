<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A panel account's browser push token lives in admin_web_push_tokens (one row per browser), so admin_users.fcm_token - one token
 * per account, written by the old bell - has no reader or writer left and goes. Nothing is lost: every token it still holds is
 * copied into admin_web_push_tokens first (the browsers keep receiving), and down() puts the column back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_users') || ! Schema::hasColumn('admin_users', 'fcm_token')) {
            return;
        }

        if (Schema::hasTable('admin_web_push_tokens')) {
            DB::statement("INSERT IGNORE INTO admin_web_push_tokens (admin_id, token_hash, token, created_at, updated_at) SELECT id, SHA2(fcm_token, 256), fcm_token, NOW(), NOW() FROM admin_users WHERE fcm_token IS NOT NULL AND fcm_token <> '' ORDER BY id");
        }

        Schema::table('admin_users', function ($table) {
            $table->dropColumn('fcm_token');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_users') && ! Schema::hasColumn('admin_users', 'fcm_token')) {
            Schema::table('admin_users', function ($table) {
                $table->text('fcm_token')->nullable();
            });
        }
    }
};
