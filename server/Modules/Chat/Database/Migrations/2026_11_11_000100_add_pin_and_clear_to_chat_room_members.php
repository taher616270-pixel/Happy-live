<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('chat_room_members')) {
            return;
        }
        Schema::table('chat_room_members', function (Blueprint $table) {
            if (! Schema::hasColumn('chat_room_members', 'pinned_at')) {
                $table->timestamp('pinned_at')->nullable();
            }
            if (! Schema::hasColumn('chat_room_members', 'cleared_seq')) {
                $table->unsignedBigInteger('cleared_seq')->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_room_members')) {
            return;
        }
        Schema::table('chat_room_members', function (Blueprint $table) {
            foreach (['pinned_at', 'cleared_seq'] as $column) {
                if (Schema::hasColumn('chat_room_members', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
