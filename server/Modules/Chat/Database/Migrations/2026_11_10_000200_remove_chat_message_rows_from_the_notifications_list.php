<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('official_messages') || ! Schema::hasColumn('official_messages', 'kind')) {
            return;
        }
        if (! DB::table('official_messages')->where('kind', 'chat.message')->exists()) {
            return;
        }
        if (! Schema::hasTable('official_messages_chat_message_backup_20261102')) {
            DB::statement('CREATE TABLE IF NOT EXISTS `official_messages_chat_message_backup_20261102` AS SELECT * FROM `official_messages` WHERE 1 = 0');
        }
        DB::statement("INSERT INTO `official_messages_chat_message_backup_20261102` SELECT * FROM `official_messages` WHERE `kind` = 'chat.message' AND `id` NOT IN (SELECT `id` FROM `official_messages_chat_message_backup_20261102`)");
        DB::table('official_messages')->where('kind', 'chat.message')->delete();
    }

    public function down(): void
    {
        if (Schema::hasTable('official_messages') && Schema::hasTable('official_messages_chat_message_backup_20261102')) {
            DB::statement('INSERT IGNORE INTO `official_messages` SELECT * FROM `official_messages_chat_message_backup_20261102`');
        }
    }
};
