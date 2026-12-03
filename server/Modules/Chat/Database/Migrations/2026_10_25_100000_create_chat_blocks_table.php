<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_blocks')) {
            Schema::create('chat_blocks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('from_uid');
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->unique(['user_id', 'from_uid'], 'chat_blocks_pair_unique');
                $table->index(['from_uid', 'user_id'], 'chat_blocks_reverse_idx');
            });
        }

        if (Schema::hasTable('black_lists')) {
            DB::statement('INSERT IGNORE INTO chat_blocks (user_id, from_uid, status, created_at, updated_at)
                SELECT user_id, from_uid, COALESCE(status, 1), created_at, updated_at FROM black_lists WHERE COALESCE(status, 1) = 1');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_blocks');
    }
};
