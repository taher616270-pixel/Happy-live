<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nothing sends the "follow back" notification any more (a follow back is a plain follow; being friends is the friend request's own
 * notice). Its template row profile.follow_back is copied to f_profile__follow_back_template_backup and deleted; the other templates are
 * not touched. down() puts the row back (when no row of that key exists) and drops the copy.
 */
return new class extends Migration
{
    private const BACKUP = 'f_profile__follow_back_template_backup';

    public function up(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        if (! Schema::hasTable(self::BACKUP)) {
            DB::statement('CREATE TABLE ' . self::BACKUP . ' LIKE notification_templates');
        }
        DB::statement('INSERT IGNORE INTO ' . self::BACKUP . ' SELECT * FROM notification_templates WHERE `key` = ?', ['profile.follow_back']);
        DB::table('notification_templates')->where('key', 'profile.follow_back')->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasTable(self::BACKUP)) {
            return;
        }
        if (! DB::table('notification_templates')->where('key', 'profile.follow_back')->exists()) {
            DB::statement('INSERT INTO notification_templates SELECT * FROM ' . self::BACKUP . ' WHERE `key` = ?', ['profile.follow_back']);
        }
        Schema::drop(self::BACKUP);
    }
};
