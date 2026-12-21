<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clean separation 2026-10-21 (owner: "any dead table is deleted"). Nine tables of the games feature that no code reads or writes
 * (grep over app/, Modules/, routes/, config/, resources/ and the seeders): the old in-app mini-games (challenges, room games and
 * their records) and the old charge wallets.
 *
 * A table that has rows is copied to <table>_backup_20261021 first (same name pattern as the other clean-ups), then dropped. Children
 * go before parents (the record tables point at each other with foreign keys).
 *
 * down(): replays the migrations that created the tables (they are still in this folder) and puts the backed-up rows back.
 */
return new class extends Migration
{
    /** children first */
    private const TABLES = [
        'record_room_game_answer_rounds', 'record_room_game_rounds', 'record_room_game_users', 'record_room_games', 'room_games',
        'user_game_challanges', 'game_wallets', 'game_charge_histories', 'games',
    ];

    /** the files that built them, in order */
    private const BUILT_BY = [
        '2023_05_22_110638_create_games_table',
        '2023_05_25_105736_change_games',
        '2023_12_06_094727_create_user_game_challanges_table',
        '2023_12_10_150515_create_room_games_table',
        '2023_12_10_150846_create_record_room_games_table',
        '2023_12_10_152415_create_record_room_game_users_table',
        '2023_12_10_153157_create_record_room_game_rounds_table',
        '2023_12_10_153530_create_record_room_game_answer_rounds_table',
        '2024_10_15_080528_create_game_charge_histories_table',
        '2024_10_15_080550_create_game_wallets_table',
        '2024_11_05_204339_add_colume_to_game_charge_histories',
        '2025_07_03_114807_change_column_in_game_wallets_table',
        '2026_06_12_120000_add_month_to_game_wallets_table',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $backup = $table . '_backup_20261021';
            if (DB::table($table)->exists() && ! Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `{$backup}` AS SELECT * FROM `{$table}`");
            }

            Schema::drop($table);
        }
    }

    public function down(): void
    {
        foreach (self::BUILT_BY as $name) {
            $file = __DIR__ . '/' . $name . '.php';
            if (! is_file($file)) {
                continue;
            }
            $migration = $this->load($file, $name);
            // a step that finds its table already there (a partial rollback) is skipped, never failed
            try {
                $migration->up();
            } catch (\Throwable $e) {
                if (! str_contains($e->getMessage(), 'already exists') && ! str_contains($e->getMessage(), 'Duplicate column')) {
                    throw $e;
                }
            }
        }

        foreach (array_reverse(self::TABLES) as $table) {
            $backup = $table . '_backup_20261021';
            if (Schema::hasTable($backup) && Schema::hasTable($table) && ! DB::table($table)->exists()) {
                DB::statement("INSERT INTO `{$table}` SELECT * FROM `{$backup}`");
            }
        }
    }

    /** the newer files return an object; the two 2023 ones declare a named class (declared once, then reused) */
    private function load(string $file, string $name): object
    {
        $class = \Illuminate\Support\Str::studly(implode('_', array_slice(explode('_', $name), 4)));
        if (class_exists($class, false)) {
            return new $class();
        }
        $result = require $file;

        return is_object($result) ? $result : new $class();
    }
};
