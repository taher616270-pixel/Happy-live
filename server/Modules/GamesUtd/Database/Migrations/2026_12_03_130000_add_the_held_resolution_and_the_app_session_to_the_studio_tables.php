<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two additions to the studio tables of the second studio: nothing that is in them is changed.
 *
 * f_games_utd__wave_flows: who settled a held win and when (`resolved_by` the admin's id, `resolved_at`), and the admin's note on a refusal (`note`).
 * A held line becomes `released` (the held coins were paid) or `declined` (they were not); `credited` and `held` keep what the call was.
 *
 * f_games_utd__wave_sessions: `app_token_id`, the id of the app's own session token that opened the game. A game session lives only as long as the
 * app session that launched it (a logout of every device ends the game at once); empty for a session made without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_games_utd__wave_flows')) {
            Schema::table('f_games_utd__wave_flows', function (Blueprint $table) {
                if (! Schema::hasColumn('f_games_utd__wave_flows', 'resolved_by')) {
                    $table->unsignedBigInteger('resolved_by')->nullable();
                }
                if (! Schema::hasColumn('f_games_utd__wave_flows', 'resolved_at')) {
                    $table->timestamp('resolved_at')->nullable();
                }
                if (! Schema::hasColumn('f_games_utd__wave_flows', 'note')) {
                    $table->string('note', 190)->nullable();
                }
            });
        }

        if (Schema::hasTable('f_games_utd__wave_sessions') && ! Schema::hasColumn('f_games_utd__wave_sessions', 'app_token_id')) {
            Schema::table('f_games_utd__wave_sessions', function (Blueprint $table) {
                $table->unsignedBigInteger('app_token_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('f_games_utd__wave_flows')) {
            foreach (['resolved_by', 'resolved_at', 'note'] as $column) {
                if (Schema::hasColumn('f_games_utd__wave_flows', $column)) {
                    Schema::table('f_games_utd__wave_flows', fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('f_games_utd__wave_sessions') && Schema::hasColumn('f_games_utd__wave_sessions', 'app_token_id')) {
            Schema::table('f_games_utd__wave_sessions', fn (Blueprint $table) => $table->dropColumn('app_token_id'));
        }
    }
};
