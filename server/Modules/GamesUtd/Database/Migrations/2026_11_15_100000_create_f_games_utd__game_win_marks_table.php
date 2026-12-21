<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One line per win the provider paid (change-balance type 2 and make-up-orders), written in the same transaction as the order claim, so the
 * admin can see a win that came with no bet of the same player in the same round (the provider's own documentation has wins with no bet before
 * them: reward types 3 to 6, and make-up-orders for a bet this server never got). The line only describes the win: the balance and the answer
 * to the provider do not depend on it.
 *
 * Own table, no column added to coin_game_users (a base-owned table). No foreign key to users: a deleted player's lines stay as the record
 * of what was paid, and the screen reads the name with a left join.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_games_utd__game_win_marks')) {
            return;
        }

        Schema::create('f_games_utd__game_win_marks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('order_id', 191);
            $table->string('game_id', 191)->nullable();
            $table->string('round_id', 191)->nullable();
            $table->unsignedSmallInteger('reward_type');
            $table->unsignedBigInteger('coins');
            $table->string('source', 16);
            $table->boolean('matched');
            $table->boolean('over_limit')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['matched', 'over_limit', 'id'], 'f_games_utd__win_marks_review_idx');
            $table->index(['user_id', 'created_at'], 'f_games_utd__win_marks_user_idx');
            $table->index('created_at', 'f_games_utd__win_marks_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_games_utd__game_win_marks');
    }
};
