<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (11-16): an amount holds 9e15 (a buyer who sets $1 = 50,000,000 coins sends more than an int's 2,147,483,647 gifts of one coin).
 * moment_user_gifts.num (how many of the gift one send carried) becomes BIGINT, still signed and without a default, as it was.
 *
 * Widening loses nothing, and the rows that exist are copied first (id and num) into f_moments__gift_num_backup_20261117 (no backup is made for an
 * empty table or when it already exists), so an upgrade keeps its data either way. Running it again changes nothing.
 *
 * down() leaves the wide column as it is: narrowing would cut a number the rule exists to keep.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moment_user_gifts') || ! Schema::hasColumn('moment_user_gifts', 'num')) {
            return;
        }
        $type = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', 'moment_user_gifts')->where('column_name', 'num')->select('data_type as type')->value('type');
        if (strtolower((string) $type) === 'bigint') {
            return;
        }

        if (! Schema::hasTable('f_moments__gift_num_backup_20261117') && DB::table('moment_user_gifts')->exists()) {
            Schema::create('f_moments__gift_num_backup_20261117', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->integer('num');
            });
            DB::table('f_moments__gift_num_backup_20261117')->insertUsing(['id', 'num'], DB::table('moment_user_gifts')->select('id', 'num'));
        }

        Schema::table('moment_user_gifts', function (Blueprint $table) {
            $table->bigInteger('num')->change();
        });
    }

    public function down(): void
    {
        // A wide column is not narrowed back: it would cut a value the rule exists to keep (the ratchet also forbids declaring a narrow amount).
    }
};
