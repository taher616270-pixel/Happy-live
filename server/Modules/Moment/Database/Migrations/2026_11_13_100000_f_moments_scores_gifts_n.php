<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many gifts each moment has collected, kept next to the other counters of the moment (f_moments__scores.gifts_n) so the feed card reads one
 * number from the row it already joins and never adds up the gift rows. The sum of the gifts already sent is written here in slices of ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_moments__scores')) {
            return;
        }

        if (! Schema::hasColumn('f_moments__scores', 'gifts_n')) {
            Schema::table('f_moments__scores', function (Blueprint $table) {
                $table->unsignedBigInteger('gifts_n')->default(0)->after('gift_coins');
            });
        }

        if (! Schema::hasTable('moment_user_gifts')) {
            return;
        }
        $slice = 2000;
        $from = (int) DB::table('moment_user_gifts')->min('moment_id');
        $max = (int) DB::table('moment_user_gifts')->max('moment_id');
        for ($low = $from; $low <= $max; $low += $slice) {
            DB::update(
                'update f_moments__scores s set s.gifts_n = (select coalesce(sum(x.num), 0) from moment_user_gifts x where x.moment_id = s.moment_id) where s.moment_id between ? and ?',
                [$low, $low + $slice - 1],
            );
        }
    }

    public function down(): void
    {
        // the number can be worked out again from the gift rows, so it goes
        if (Schema::hasColumn('f_moments__scores', 'gifts_n')) {
            Schema::table('f_moments__scores', function (Blueprint $table) {
                $table->dropColumn('gifts_n');
            });
        }
    }
};
