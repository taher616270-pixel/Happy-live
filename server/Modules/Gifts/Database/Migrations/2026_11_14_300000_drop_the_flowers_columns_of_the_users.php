<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-14: the flowers are removed ("we had them long ago, we do not want them"). `users.flowers` and
 * `users.flowers_value` were added by 2022_11_18_030162; nothing reads or writes them any more.
 *
 * Nothing is lost silently: the id and the two values of every user that holds a value other than zero are copied first into
 * `f_gifts__flowers_backup_20261114` (up() keeps it), and down() puts the columns back with those values.
 * Safe to run any number of times: a column that is not there is skipped, and a second run only refreshes the copy while a column is still there.
 */
return new class extends Migration
{
    private const BACKUP = 'f_gifts__flowers_backup_20261114';

    private const COLUMNS = ['flowers', 'flowers_value'];

    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $present = array_values(array_filter(self::COLUMNS, fn (string $c) => Schema::hasColumn('users', $c)));
        if ($present === []) {
            return;
        }

        $this->ensureBackup();
        $this->copyToBackup($present);

        Schema::table('users', fn (Blueprint $t) => $t->dropColumn($present));
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (! Schema::hasColumn('users', 'flowers')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers` bigint(20) unsigned DEFAULT 0 COMMENT \'زهور\'');
        }
        if (! Schema::hasColumn('users', 'flowers_value')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `flowers_value` decimal(20,4) DEFAULT 0.0000 COMMENT \'قيمة الزهور\'');
        }

        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }

        DB::table(self::BACKUP)->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->id)->update(['flowers' => $row->flowers, 'flowers_value' => $row->flowers_value]);
            }
        });
    }

    private function ensureBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return;
        }

        Schema::create(self::BACKUP, function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('flowers')->nullable();
            $t->decimal('flowers_value', 20, 4)->nullable();
        });
    }

    /** @param  list<string>  $present  the columns that are still on `users` */
    private function copyToBackup(array $present): void
    {
        $hasFlowers = in_array('flowers', $present, true);
        $hasValue = in_array('flowers_value', $present, true);

        $query = DB::table('users')->select([
            'id',
            $hasFlowers ? 'flowers' : DB::raw('NULL AS flowers'),
            $hasValue ? 'flowers_value' : DB::raw('NULL AS flowers_value'),
        ])->where(function ($w) use ($hasFlowers, $hasValue) {
            if ($hasFlowers) {
                $w->orWhere(fn ($q) => $q->whereNotNull('flowers')->where('flowers', '!=', 0));
            }
            if ($hasValue) {
                $w->orWhere(fn ($q) => $q->whereNotNull('flowers_value')->where('flowers_value', '!=', 0));
            }
        });

        // a row already copied (an earlier run that stopped before the drop) is refreshed from the live value; a column already gone keeps its saved value
        foreach ($query->orderBy('id')->cursor() as $row) {
            $set = [];
            if ($hasFlowers) {
                $set['flowers'] = $row->flowers;
            }
            if ($hasValue) {
                $set['flowers_value'] = $row->flowers_value;
            }
            DB::table(self::BACKUP)->updateOrInsert(['id' => $row->id], $set);
        }
    }
};
