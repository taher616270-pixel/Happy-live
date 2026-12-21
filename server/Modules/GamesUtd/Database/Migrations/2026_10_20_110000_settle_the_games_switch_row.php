<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The games feature's app switch is the app_features row 'games'. 2026_10_02_120000 (moved here with the module, same name,
 * same bytes) inserts it OPEN whenever the module's migrations run, and that was right for a server that already had the
 * games live. It is wrong for feature:install on an empty server, which must leave the switch CLOSED until the owner opens it
 * (feature:open).
 *
 * The two cases are told apart by what the server holds, never by a batch number. The row is closed only when ALL of these
 * hold: nobody ever played (coin_game_users is empty), the catalogue is empty (all_games), the row is untouched
 * (created_at = updated_at) and open, and it was created in this very run (the last ten minutes). Anything else leaves the row
 * as it is.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('all_games') || ! Schema::hasTable('coin_game_users')) {
            return;
        }

        $row = DB::table('app_features')->where('slug', 'games')->first(['status', 'created_at', 'updated_at']);
        if ($row === null) {
            return;
        }

        $hasGameData = DB::table('all_games')->exists() || DB::table('coin_game_users')->exists();
        $justInserted = (string) $row->created_at === (string) $row->updated_at
            && strtotime((string) $row->created_at) >= time() - 600;

        if (! $hasGameData && (int) $row->status === 1 && $justInserted) {
            DB::table('app_features')->where('slug', 'games')->where('status', 1)
                ->whereColumn('created_at', 'updated_at')->update(['status' => 0]);
        }
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
