<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * user_settings.show_entrance held "show the entrance effect of the person who walks in" (default 1). Nothing reads or writes it any more and no
 * new user gets the value (it left Database/user-settings-columns.json in 2.1.52). Listed in legacy_migrations (it is a drop).
 *
 * Every row whose value is not 1 (0, or NULL) is copied to f_mall__user_settings_entrance_backup_20261107 (settings id, user_id, value) first and
 * the copy is counted against the source; the column is dropped only when every one of those rows is in the backup with the same value. Not
 * equal: nothing is dropped, the error says what to do, and the next run tries again. Safe to run any number of times, and on a database that
 * never had the column.
 */
return new class extends Migration
{
    private const BACKUP = 'f_mall__user_settings_entrance_backup_20261107';

    public function up(): void
    {
        if (! Schema::hasTable('user_settings') || ! Schema::hasColumn('user_settings', 'show_entrance')) {
            return;
        }

        $held = DB::table('user_settings')->whereRaw('NOT (`show_entrance` <=> 1)')->count();

        if ($held > 0) {
            if (! Schema::hasTable(self::BACKUP)) {
                Schema::create(self::BACKUP, function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->tinyInteger('show_entrance')->nullable();
                });
            }

            DB::table(self::BACKUP)->insertUsing(
                ['id', 'user_id', 'show_entrance'],
                DB::table('user_settings')->select('id', 'user_id', 'show_entrance')->whereRaw('NOT (`show_entrance` <=> 1)')->whereNotIn('id', DB::table(self::BACKUP)->select('id'))
            );

            $missing = DB::table('user_settings as s')
                ->whereRaw('NOT (s.`show_entrance` <=> 1)')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from(self::BACKUP . ' as b')->whereColumn('b.id', 's.id')->whereRaw('b.`show_entrance` <=> s.`show_entrance`'))
                ->count();

            if ($missing > 0) {
                Log::error("user_settings.show_entrance is not dropped: {$missing} of {$held} value(s) are not in " . self::BACKUP . '. Nothing was changed. Step: look at that table (a row with another value, or a missing one), fix or remove the wrong rows, then run php artisan feature:upgrade mall again.');

                return;
            }
        }

        try {
            DB::statement('ALTER TABLE `user_settings` DROP COLUMN `show_entrance`, ALGORITHM=INSTANT');
        } catch (QueryException) {
            // a server that cannot drop instantly (older MySQL) drops it the ordinary way
            Schema::table('user_settings', fn (Blueprint $table) => $table->dropColumn('show_entrance'));
        }
    }

    public function down(): void
    {
        // nothing: the column held a switch the store no longer has, and the copy of its values stays in the backup table
    }
};
