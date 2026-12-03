<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * moment.comment_num and moment.like_num: nothing writes them (the API, the panel and the app all count the likes and comments rows).
 * Owner 2026-10-21: a dead column is deleted. A row that holds a non-zero value (there should be none) is copied first to
 * `moment_dead_columns_backup_20261021`, and when the copy cannot be made the migration fails (it is not recorded as done) and the columns stay. Safe to run any number of times.
 */
return new class extends Migration
{
    private const COLUMNS = ['comment_num', 'like_num'];

    public function up(): void
    {
        if (! Schema::hasTable('moment')) {
            return;
        }
        $present = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('moment', $c)));
        if ($present === []) {
            return;
        }

        $held = DB::table('moment')->where(function ($q) use ($present) {
            foreach ($present as $column) {
                $q->orWhere($column, '<>', 0);
            }
        })->count();

        if ($held > 0) {
            if (! Schema::hasTable('moment_dead_columns_backup_20261021')) {
                $list = implode(', ', array_map(fn ($c) => "`{$c}`", $present));
                $where = implode(' OR ', array_map(fn ($c) => "`{$c}` <> 0", $present));
                DB::statement("CREATE TABLE IF NOT EXISTS `moment_dead_columns_backup_20261021` AS SELECT `id`, {$list} FROM `moment` WHERE {$where}");
            }
            if (DB::table('moment_dead_columns_backup_20261021')->count() !== $held) {
                throw new \RuntimeException('moment_dead_columns_backup_20261021 does not hold the rows of moment.comment_num / like_num; the columns are kept. Fix or drop the backup table and run the migration again.');
            }
        }

        Schema::table('moment', fn (Blueprint $t) => $t->dropColumn($present));
    }

    /** Puts the columns back (zero) and refills them from the backup when there is one. */
    public function down(): void
    {
        if (! Schema::hasTable('moment')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('moment', $column)) {
                Schema::table('moment', fn (Blueprint $t) => $t->integer($column)->default(0));
            }
        }
        if (Schema::hasTable('moment_dead_columns_backup_20261021')) {
            DB::statement('UPDATE `moment` `t` JOIN `moment_dead_columns_backup_20261021` `b` ON `b`.`id` = `t`.`id` SET `t`.`comment_num` = `b`.`comment_num`, `t`.`like_num` = `b`.`like_num`');
        }
    }
};
