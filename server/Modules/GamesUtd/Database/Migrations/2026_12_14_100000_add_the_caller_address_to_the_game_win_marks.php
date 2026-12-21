<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The address a win was sent from, so an admin can tell the studio's server from another one. Older lines stay empty. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_games_utd__game_win_marks') && ! Schema::hasColumn('f_games_utd__game_win_marks', 'source_ip')) {
            Schema::table('f_games_utd__game_win_marks', fn (Blueprint $table) => $table->string('source_ip', 45)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('f_games_utd__game_win_marks', 'source_ip')) {
            Schema::table('f_games_utd__game_win_marks', fn (Blueprint $table) => $table->dropColumn('source_ip'));
        }
    }
};
