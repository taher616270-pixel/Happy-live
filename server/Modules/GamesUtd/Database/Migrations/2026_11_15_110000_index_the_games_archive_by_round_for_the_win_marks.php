<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The win mark asks the games archive "did this player bet in this round of this game" (WinMarker::hasBet), on the payout path. The
 * archive's own indexes stop at (user_id, game_id), so a heavy player's lookup scanned every archived round of that game (about 640 ms on
 * 200 000 rows of one player and game). With round_id in the key it is a lookup. Only an index; no column or row changes, and an archive
 * that does not exist (the games feature without it) is left alone.
 */
return new class extends Migration
{
    private const INDEX = 'cgu_archive_user_game_round_idx';

    public function up(): void
    {
        if (! Schema::hasTable('coin_game_users_archive') || Schema::hasIndex('coin_game_users_archive', self::INDEX)) {
            return;
        }

        Schema::table('coin_game_users_archive', function (Blueprint $table) {
            $table->index(['user_id', 'game_id', 'round_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('coin_game_users_archive') && Schema::hasIndex('coin_game_users_archive', self::INDEX)) {
            Schema::table('coin_game_users_archive', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }
};
