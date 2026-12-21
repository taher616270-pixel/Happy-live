<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The games studios (owner 12-03: every provider is shown by a number, «Games studio 1», «Games studio 2», in the order it was switched on, and the
 * admin opens and closes each one; more than one can be open together) and the sessions of the second studio's token.
 *
 * Studios: one line per studio that was ever switched on here. `number` is given once, at the first switch-on (empty until then; settings can be saved before), and never changes or repeats, so a
 * studio keeps its name for the players. `enabled` is the admin's switch for the studios that keep their own state here; the first studio's switch is
 * still `game_provider_settings.is_active` (nothing of it moves). `settings` is an encrypted JSON document (keys, signing secret, limits): never
 * readable in the table.
 *
 * Sessions: one line per (player, game, environment). The signed token carries the id of its line (`jti`); closing the line ends the token at once.
 * No foreign keys: a deleted player's lines are only history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_games_utd__studios')) {
            Schema::create('f_games_utd__studios', function (Blueprint $table) {
                $table->id();
                $table->string('provider_code', 32)->unique('f_games_utd__studios_code_uq');
                $table->unsignedSmallInteger('number')->nullable()->unique('f_games_utd__studios_number_uq');
                $table->boolean('enabled')->default(false);
                $table->timestamp('activated_at')->nullable();
                $table->text('settings')->nullable();
                $table->timestamps();
            });
        }

        // the first studio is the one every server already has: a server that has switched it on keeps it as number 1 (its row is the provider's own, so nothing of it moves)
        if (Schema::hasTable('game_provider_settings') && Schema::hasTable('f_games_utd__studios')
            && ! \Illuminate\Support\Facades\DB::table('f_games_utd__studios')->where('provider_code', 'utd')->exists()) {
            $first = \Illuminate\Support\Facades\DB::table('game_provider_settings')->where('provider_code', 'utd')->first();
            if ($first !== null && ((int) $first->is_active === 1 || ! empty($first->app_key))) {
                \Illuminate\Support\Facades\DB::table('f_games_utd__studios')->insert([
                    'provider_code' => 'utd', 'number' => 1, 'enabled' => (int) $first->is_active === 1,
                    'activated_at' => $first->created_at ?? now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if (! Schema::hasTable('f_games_utd__wave_sessions')) {
            Schema::create('f_games_utd__wave_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('game_id', 64);
                $table->string('env', 8);
                $table->string('jti', 64)->unique('f_games_utd__wave_sessions_jti_uq');
                $table->timestamp('expires_at');
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'game_id', 'env'], 'f_games_utd__wave_sessions_pair_uq');
                $table->index('expires_at', 'f_games_utd__wave_sessions_exp_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_games_utd__wave_sessions');
        Schema::dropIfExists('f_games_utd__studios');
    }
};
