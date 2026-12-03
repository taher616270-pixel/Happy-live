<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_messages')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                if (!$this->indexExists('chat_messages', 'idx_chat_update')) {
                    $table->index(['chat_room_id', 'user_id', 'status'], 'idx_chat_update');
                }
            });
        }

        if (Schema::hasTable('chat_rooms')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                if (!$this->indexExists('chat_rooms', 'idx_user_rooms')) {
                    $table->index(['user_id', 'user_id2'], 'idx_user_rooms');
                }
            });
        }

        if (Schema::hasColumn('users', 'last_seen_at') && Schema::hasColumn('users', 'online')) {
            Schema::table('users', function (Blueprint $table) {
                if (!$this->indexExists('users', 'idx_last_seen')) {
                    $table->index(['last_seen_at', 'online'], 'idx_last_seen');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chat_messages')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                if ($this->indexExists('chat_messages', 'idx_chat_update')) {
                    $table->dropIndex('idx_chat_update');
                }
            });
        }

        if (Schema::hasTable('chat_rooms')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                if ($this->indexExists('chat_rooms', 'idx_user_rooms')) {
                    $table->dropIndex('idx_user_rooms');
                }
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if ($this->indexExists('users', 'idx_last_seen')) {
                $table->dropIndex('idx_last_seen');
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        return Schema::hasIndex($table, $index);
    }
};
