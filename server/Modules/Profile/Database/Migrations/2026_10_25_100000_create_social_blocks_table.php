<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The social feature's own block list: who may not open whose profile, and whose follows end. user_id blocked from_uid.
 *
 * A server that kept one personal block list in `black_lists` (before every feature had its own) gives this feature its rows here,
 * once: INSERT IGNORE, so running it again changes nothing, and `black_lists` is only read, never changed or emptied.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('social_blocks')) {
            Schema::create('social_blocks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('from_uid');
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->unique(['user_id', 'from_uid'], 'social_blocks_pair_unique');
                $table->index(['from_uid', 'user_id'], 'social_blocks_reverse_idx');
            });
        }

        if (Schema::hasTable('black_lists')) {
            DB::statement('INSERT IGNORE INTO social_blocks (user_id, from_uid, status, created_at, updated_at)
                SELECT user_id, from_uid, COALESCE(status, 1), created_at, updated_at FROM black_lists');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_blocks');
    }
};
