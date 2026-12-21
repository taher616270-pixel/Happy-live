<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Games stored as type 4 cannot be opened.
 *
 * GamesView.openGame() in the app launches a game only when its type is 3; anything else renders `const SizedBox()`
 * inside a transparent modal sheet, so a tap shows nothing. The grid, the form and the JSON import of the panel
 * offered only type 4.
 *
 * The launcher outside a room has no type check, so the same games open from the home screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('all_games')) {
            return;
        }

        // The values are written out, not read from AllGame::TYPE_*.
        //
        // Migrations can run before the code that comes with them
        // (--migrate-first), and the older model has no such constant.
        //
        // 4 = the legacy type, 3 = the type the app can actually open.
        $moved = DB::table('all_games')
            ->where('type', 4)
            ->update(['type' => 3, 'updated_at' => now()]);

        if ($moved > 0) {
            Log::info('move_games_to_the_launchable_type: games moved to the type the app opens', [
                'rows' => $moved,
                'from' => 4,
                'to'   => 3,
            ]);
        }
    }

    /**
     * Deliberately not reversed: putting these rows back on type 4 would restore
     * games that open to a blank screen. Nothing reads the old value.
     */
    public function down(): void
    {
    }
};
