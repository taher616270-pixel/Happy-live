<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Who has had the games opened for good: the first time a user meets any condition the installed features register for the games
 * (a VIP level, a charged amount, a level, an agency...), a row is written here and the games stay open for him even when the condition
 * is gone. One row per user; the row keeps the first condition that opened them and the moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_games__unlocks')) {
            return;
        }

        Schema::create('f_games__unlocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('condition_key', 64);
            $table->timestamp('unlocked_at')->useCurrent();
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_games__unlocks');
    }
};
