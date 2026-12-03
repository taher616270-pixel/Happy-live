<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * gifts.name / gifts.e_name to 100 and gift_logs.giftName to 150, as the rooms' 2026_05_18_053056_optimize_varchar_lengths used to do on these two
 * tables of this feature (an install of the rooms next to the gifts tripped the installer's base-structure guard: a feature may not alter another's
 * table). Same sizes: where the columns are already short this changes nothing. A column holding a longer value is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gifts')) {
            $longest = DB::selectOne('SELECT MAX(LENGTH(name)) AS a, MAX(LENGTH(e_name)) AS b FROM gifts');
            $fits = (int) ($longest->a ?? 0) <= 100 && (int) ($longest->b ?? 0) <= 100;
            if ($fits) {
                Schema::table('gifts', function (Blueprint $table) {
                    $table->string('name', 100)->nullable()->change();
                    $table->string('e_name', 100)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('gift_logs') && (int) (DB::selectOne('SELECT MAX(LENGTH(giftName)) AS m FROM gift_logs')->m ?? 0) <= 150) {
            Schema::table('gift_logs', function (Blueprint $table) {
                $table->string('giftName', 150)->change();
            });
        }
    }

    public function down(): void
    {
        // nothing: widening the columns again would only undo an optimisation
    }
};
