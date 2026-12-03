<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'idx_chat_messages_room_edited';

    public function up(): void
    {
        if (! Schema::hasTable('chat_messages')) {
            return;
        }

        if (! Schema::hasColumn('chat_messages', 'edited_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable();
            });
        }

        if (! Schema::hasIndex('chat_messages', self::INDEX)) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->index(['chat_room_id', 'edited_at'], self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_messages')) {
            return;
        }

        if (Schema::hasIndex('chat_messages', self::INDEX)) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }

        if (Schema::hasColumn('chat_messages', 'edited_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->dropColumn('edited_at');
            });
        }
    }
};
