<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * The old column of the catalogue (the one screen_mode copied in 2026_11_06_210000) is dropped. Nothing reads it any more.
 * Safe on every database and on a second run: no table or no column - nothing happens. A value the copy did not carry over to
 * screen_mode (in_room set, screen_mode 0) stops the drop with an error that says what to do. Rows that hold a value are copied to
 * f_games__screen_flag_backup_20261106 first and counted; the column is dropped only when the count matches.
 */
return new class extends Migration
{
    private const TABLE = 'all_games';

    private const BACKUP = 'f_games__screen_flag_backup_20261106';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'in_room')) {
            return;
        }

        if (! Schema::hasColumn(self::TABLE, 'screen_mode')) {
            Log::error('all_games.in_room is kept: all_games has no screen_mode column to hold its values. Run the migration 2026_11_06_210000_all_games_screen_mode_copies_the_in_room_column first, then `php artisan migrate` again.');

            return;
        }

        $notCopied = DB::table(self::TABLE)->where('in_room', '<>', 0)->where('screen_mode', 0)->count();
        if ($notCopied !== 0) {
            Log::error('all_games.in_room is kept: ' . $notCopied . ' game(s) hold a value in it that screen_mode does not hold. Nothing was dropped. Copy it with `UPDATE all_games SET screen_mode = in_room WHERE screen_mode = 0 AND in_room <> 0`, then run `php artisan migrate` again.');

            return;
        }

        if (! $this->keepTheValues()) {
            return;
        }

        try {
            DB::statement('ALTER TABLE `all_games` DROP COLUMN `in_room`, ALGORITHM=INSTANT');
        } catch (QueryException $e) {
            if (! $this->algorithmIsNotSupported($e)) {
                throw $e;
            }
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('in_room'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'in_room')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->integer('in_room')->default(0);
            });
        }
    }

    private function algorithmIsNotSupported(QueryException $e): bool
    {
        return in_array((int) ($e->errorInfo[1] ?? 0), [1845, 1064], true) && stripos((string) ($e->errorInfo[2] ?? ''), 'INSTANT') !== false;
    }

    private function keepTheValues(): bool
    {
        $expected = DB::table(self::TABLE)->where('in_room', '<>', 0)->count();
        if ($expected === 0) {
            return true;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->integer('in_room')->default(0);
            });
        }

        DB::statement('INSERT IGNORE INTO `' . self::BACKUP . '` (`id`, `in_room`) SELECT `id`, `in_room` FROM `all_games` WHERE `in_room` <> 0');

        $kept = DB::table(self::TABLE . ' as g')
            ->join(self::BACKUP . ' as b', 'b.id', '=', 'g.id')
            ->whereColumn('b.in_room', 'g.in_room')
            ->where('g.in_room', '<>', 0)
            ->count();

        if ($kept !== $expected) {
            Log::error('all_games.in_room is kept: ' . $expected . ' game(s) hold a value in it but only ' . $kept . ' are copied equal into ' . self::BACKUP . '. Nothing was dropped. Fix the copy table, then run `php artisan migrate` again.');

            return false;
        }

        return true;
    }
};
