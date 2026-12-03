<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_blocks') || ! Schema::hasTable('social_blocks')) {
            return;
        }

        DB::statement('CREATE TABLE IF NOT EXISTS f_chat__blocks_deleted_backup LIKE chat_blocks');
        DB::statement('INSERT IGNORE INTO f_chat__blocks_deleted_backup SELECT * FROM chat_blocks');

        $missing = DB::table('chat_blocks as c')->leftJoin('f_chat__blocks_deleted_backup as b', 'b.id', '=', 'c.id')->whereNull('b.id')->count();
        if ($missing > 0) {
            throw new \RuntimeException("chat_blocks was not copied whole: {$missing} rows are missing from f_chat__blocks_deleted_backup");
        }

        DB::statement('INSERT IGNORE INTO social_blocks (user_id, from_uid, status, created_at, updated_at)
            SELECT user_id, from_uid, 1, created_at, updated_at FROM chat_blocks WHERE COALESCE(status, 1) = 1 AND user_id <> from_uid');

        DB::statement('UPDATE social_blocks s JOIN chat_blocks c ON c.user_id = s.user_id AND c.from_uid = s.from_uid
            SET s.status = 1 WHERE COALESCE(c.status, 1) = 1 AND c.user_id <> c.from_uid AND s.status <> 1');

        Schema::drop('chat_blocks');
    }

    public function down(): void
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

        if (Schema::hasTable('f_chat__blocks_deleted_backup')) {
            DB::statement('INSERT IGNORE INTO chat_blocks SELECT * FROM f_chat__blocks_deleted_backup');
        }
    }
};
