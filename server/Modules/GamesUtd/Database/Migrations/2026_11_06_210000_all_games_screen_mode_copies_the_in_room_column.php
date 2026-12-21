<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The column that picks which link of a game the app loads (half / full / HD screen) is named for what it does: screen_mode.
 * Additive: the new column is added (when it is not there yet) and the old values are copied into it; the code reads screen_mode only.
 * The old in_room column stays untouched for a later migration of its own. Safe on every database: one that only has in_room, one that
 * has both, and one that only has screen_mode (a rename done by hand earlier) - a second run copies nothing it has not copied.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('all_games')) {
            return;
        }
        if (! Schema::hasColumn('all_games', 'screen_mode')) {
            Schema::table('all_games', function (Blueprint $table) {
                $table->integer('screen_mode')->default(0);
            });
        }
        if (Schema::hasColumn('all_games', 'in_room')) {
            DB::table('all_games')->where('screen_mode', 0)->where('in_room', '<>', 0)->update(['screen_mode' => DB::raw('in_room')]);
        }
    }

    public function down(): void
    {
    }
};
