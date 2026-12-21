<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The virtual world's two small tables.
 *
 * Launch tokens: the token the app hands the world game is NOT a Sanctum token (a Sanctum token with an ability still opens every API route that
 * does not ask for the ability). It is 32 random bytes, only its hash is kept here, it belongs to one player, lives minutes, and the wallet
 * callbacks of games_utd accept it for the world's game id and for nothing else.
 *
 * Purchases: one line per world charge, written in the same transaction as the order claim: who paid which order and how much. It is also what lets
 * a retry of a settled order be tied to the player who paid it.
 *
 * No foreign keys: a deleted player's lines stay as the record of what was charged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_games_utd__world_launch_tokens')) {
            Schema::create('f_games_utd__world_launch_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('token_hash', 64)->unique('f_games_utd__world_tokens_hash_uq');
                $table->timestamp('expires_at');
                $table->timestamp('created_at')->nullable();

                $table->index('user_id', 'f_games_utd__world_tokens_user_idx');
                $table->index('expires_at', 'f_games_utd__world_tokens_exp_idx');
            });
        }

        if (! Schema::hasTable('f_games_utd__world_purchases')) {
            Schema::create('f_games_utd__world_purchases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('order_hash', 64)->unique('f_games_utd__world_buys_order_uq');
                $table->unsignedBigInteger('coins');
                $table->timestamp('created_at')->nullable();

                $table->index(['user_id', 'created_at'], 'f_games_utd__world_buys_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_games_utd__world_purchases');
        Schema::dropIfExists('f_games_utd__world_launch_tokens');
    }
};
