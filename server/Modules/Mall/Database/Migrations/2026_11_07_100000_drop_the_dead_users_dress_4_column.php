<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * users.dress_4 held the id of the "halo on the mic" a user wore (ware type 21). The type is gone, WearService::DRESS names dress_1..dress_3 only,
 * and nothing reads or writes the column. Listed in legacy_migrations (it is a drop).
 *
 * Every id with a value (not NULL, not 0) is copied to f_mall__users_dress4_backup_20261107 first and the copy is counted against the source; the
 * column is dropped only when every one of those rows is in the backup. Not equal: nothing is dropped, a warning is logged, and the next run
 * tries again. Safe to run any number of times, and on a database that never had the column.
 */
return new class extends Migration
{
    private const BACKUP = 'f_mall__users_dress4_backup_20261107';

    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'dress_4')) {
            return;
        }

        $held = DB::table('users')->whereNotNull('dress_4')->where('dress_4', '<>', 0)->count();

        if ($held > 0) {
            if (! Schema::hasTable(self::BACKUP)) {
                Schema::create(self::BACKUP, function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->unsignedInteger('dress_4');
                });
            }

            DB::table(self::BACKUP)->insertUsing(
                ['id', 'dress_4'],
                DB::table('users')->select('id', 'dress_4')->whereNotNull('dress_4')->where('dress_4', '<>', 0)->whereNotIn('id', DB::table(self::BACKUP)->select('id'))
            );

            $missing = DB::table('users as u')
                ->whereNotNull('u.dress_4')->where('u.dress_4', '<>', 0)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from(self::BACKUP . ' as b')->whereColumn('b.id', 'u.id')->whereColumn('b.dress_4', 'u.dress_4'))
                ->count();

            if ($missing > 0) {
                Log::warning("users.dress_4 is not dropped: {$missing} of {$held} value(s) are not in " . self::BACKUP . '. Nothing was changed.');

                return;
            }
        }

        try {
            DB::statement('ALTER TABLE `users` DROP COLUMN `dress_4`, ALGORITHM=INSTANT');
        } catch (QueryException) {
            // a server that cannot drop instantly (older MySQL) drops it the ordinary way
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('dress_4'));
        }
    }

    public function down(): void
    {
        // nothing: the column held a wear the store no longer has, and the copy of its values stays in the backup table
    }
};
