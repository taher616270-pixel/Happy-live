<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The record of every call to the wallet of a provider studio that calls with a player token and no order id (the second studio first): one line per
 * call, whatever the answer, so a refused call, a held win and a repeat are all visible and can be put right by hand.
 *
 * `studio` is the studio's number. `session_id` is the line of the studio's session table the token belongs to (no foreign key). `status`: applied
 * (the coins moved), duplicate (a repeat of a win, nothing moved), held (a win kept back for the admin: `held` coins), rejected (`reason` says why).
 * `credited` is the coins that moved (a bet counts as the amount taken). `dedupe_key` is set on a win only (session + amount + a bucket of the repeat
 * window) and its unique index is the second line of defence behind the check made under the player's row lock.
 *
 * No foreign keys: a deleted player's lines stay as the record of what moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_games_utd__wave_flows')) {
            return;
        }

        Schema::create('f_games_utd__wave_flows', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('studio')->default(2);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedTinyInteger('type')->nullable();
            $table->string('raw_amount', 64)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->unsignedBigInteger('credited')->default(0);
            $table->unsignedBigInteger('held')->default(0);
            $table->string('status', 12);
            $table->string('reason', 32)->nullable();
            $table->bigInteger('balance_after')->nullable();
            $table->string('dedupe_key', 64)->nullable()->unique('f_games_utd__wave_flows_dedupe_uq');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at'], 'f_games_utd__wave_flows_user_idx');
            $table->index(['studio', 'status', 'created_at'], 'f_games_utd__wave_flows_status_idx');
            $table->index(['session_id', 'type', 'created_at'], 'f_games_utd__wave_flows_sess_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_games_utd__wave_flows');
    }
};
