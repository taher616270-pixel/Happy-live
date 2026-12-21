<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Drops what the games feature no longer reads.
 *
 * 1) The mic-seat games cluster (the /api/webhook/* routes, game_seats, game_sessions, reward_winner_games). A table
 * that has a row is left in place and logged: nothing is lost.
 *
 * 2) The columns of game_provider_settings nothing reads any more (only provider_code, provider_name, app_key and
 * is_active are read). Their values go to game_provider_settings_backup_20261021 first.
 *
 * down(): recreates the three tables as they were (empty) and the columns (empty); the values are in the backup
 * table.
 */
return new class extends Migration
{
    private const DEAD_COLUMNS = [
        'app_id', 'app_secret', 'base_url', 'callback_url', 'channel', 'gsp', 'extra_settings',
        'webhook_routes', 'webhook_sign_key_source', 'ip_allowlist',
    ];

    public function up(): void
    {
        foreach (['game_seats', 'game_sessions', 'reward_winner_games'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (DB::table($table)->exists()) {
                Log::warning("games_utd drop: {$table} has rows, left in place");

                continue;
            }
            Schema::drop($table);
        }

        $present = array_values(array_filter(self::DEAD_COLUMNS, fn ($c) => Schema::hasColumn('game_provider_settings', $c)));
        if (! Schema::hasTable('game_provider_settings') || $present === []) {
            return;
        }

        if (! Schema::hasTable('game_provider_settings_backup_20261021')) {
            DB::statement('CREATE TABLE game_provider_settings_backup_20261021 AS SELECT * FROM game_provider_settings');
        }
        Schema::table('game_provider_settings', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('game_seats')) {
            Schema::create('game_seats', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('room_id')->index();
                $table->string('game_id')->index();
                $table->string('orderId');
                $table->integer('location')->nullable();
                $table->bigInteger('fees');
                $table->integer('end_rank')->nullable();
                $table->integer('coin_reward')->default(0);
                $table->timestamps();
                $table->index(['room_id', 'game_id', 'location'], 'game_seats_room_game_location_idx');
            });
            DB::statement('ALTER TABLE game_seats ADD COLUMN active_location INT GENERATED ALWAYS AS (CASE WHEN end_rank IS NULL AND location IS NOT NULL THEN location ELSE NULL END) STORED');
            DB::statement('ALTER TABLE game_seats ADD UNIQUE INDEX game_seats_active_seat_unique (room_id, game_id, active_location)');
        }

        if (! Schema::hasTable('game_sessions')) {
            Schema::create('game_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('game_id')->index();
                $table->string('room_id')->index();
                $table->string('orderId')->nullable();
                $table->string('owner_uid')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->string('reason')->nullable();
                $table->boolean('room_destroy')->default(false);
                $table->json('player_list')->nullable();
                $table->json('rankList')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('reward_winner_games')) {
            Schema::create('reward_winner_games', function (Blueprint $table) {
                $table->id();
                $table->integer('rank')->unique();
                $table->bigInteger('reward_coins');
                $table->timestamps();
            });
        }

        if (Schema::hasTable('game_provider_settings')) {
            Schema::table('game_provider_settings', function (Blueprint $table) {
                foreach ([
                    'app_id' => fn () => $table->string('app_id')->nullable(),
                    'app_secret' => fn () => $table->string('app_secret')->nullable(),
                    'base_url' => fn () => $table->string('base_url')->nullable(),
                    'callback_url' => fn () => $table->string('callback_url')->nullable(),
                    'channel' => fn () => $table->string('channel')->nullable(),
                    'gsp' => fn () => $table->string('gsp')->nullable(),
                    'extra_settings' => fn () => $table->json('extra_settings')->nullable(),
                    'webhook_routes' => fn () => $table->json('webhook_routes')->nullable(),
                    'webhook_sign_key_source' => fn () => $table->string('webhook_sign_key_source')->default('app_id'),
                    'ip_allowlist' => fn () => $table->text('ip_allowlist')->nullable(),
                ] as $column => $add) {
                    if (! Schema::hasColumn('game_provider_settings', $column)) {
                        $add();
                    }
                }
            });
        }
    }
};
