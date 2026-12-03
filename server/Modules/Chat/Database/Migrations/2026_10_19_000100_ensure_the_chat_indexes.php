<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureOn('chat_messages', 'idx_chatroom_status', ['chat_room_id', 'status'], fn () => Schema::table('chat_messages', fn (Blueprint $t) => $t->index(['chat_room_id', 'status'], 'idx_chatroom_status')));
        $this->ensureOn('chat_messages', 'idx_room_user_status', ['chat_room_id', 'user_id', 'status'], fn () => Schema::table('chat_messages', fn (Blueprint $t) => $t->index(['chat_room_id', 'user_id', 'status'], 'idx_room_user_status')));
        $this->ensureOn('chat_messages', 'idx_status', ['status'], fn () => Schema::table('chat_messages', fn (Blueprint $t) => $t->index(['status'], 'idx_status')));
        $this->ensureOn('chat_messages', 'idx_room_created', ['chat_room_id', 'created_at'], fn () => Schema::table('chat_messages', fn (Blueprint $t) => $t->index(['chat_room_id', 'created_at'], 'idx_room_created')));
        $this->ensureOn('chat_rooms', 'idx_user_rooms', ['user_id', 'user_id2'], fn () => Schema::table('chat_rooms', fn (Blueprint $t) => $t->index(['user_id', 'user_id2'], 'idx_user_rooms')));
        $this->ensureUsersIndexes();
    }

    private function ensureUsersIndexes(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'online') || ! Schema::hasColumn('users', 'last_seen_at')) {
            return;
        }
        if (! $this->indexExists('users', 'idx_users_online_lastseen')) {
            Schema::table('users', fn (Blueprint $t) => $t->index(['online', 'last_seen_at'], 'idx_users_online_lastseen'));
        }
        if (! $this->indexExists('users', 'idx_last_seen')) {
            Schema::table('users', fn (Blueprint $t) => $t->index(['last_seen_at', 'online'], 'idx_last_seen'));
        }
    }

    public function down(): void
    {
    }

    private function ensureOn(string $table, string $name, array $columns, \Closure $add): void
    {
        if (! Schema::hasTable($table) || $this->indexExists($table, $name)) {
            return;
        }
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }
        $add();
    }

    private function indexExists(string $table, string $name): bool
    {
        return DB::selectOne(
            'SELECT 1 AS found FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $name]
        ) !== null;
    }
};
