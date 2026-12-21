<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * all_games is the catalog the app's launcher reads, and it did not say WHO serves each game. The provider lived only
 * in game_provider_settings, with nothing pointing at it: with its row deleted, the catalog still looks healthy while
 * its games point at nobody. This column makes the link explicit.
 *
 * The backfill is 'utd' for every existing row: it is the only provider the individual-game path has had
 * (VerifyLeaderCCMiddleWare iterates ['utd']), so the column returns what the code already assumes.
 *
 * Not a foreign key to game_provider_settings.provider_code: that would change what the panel is allowed to delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('all_games') || Schema::hasColumn('all_games', 'provider_code')) {
            return;
        }

        Schema::table('all_games', function (Blueprint $table) {
            $table->string('provider_code')->default('utd')->after('id')->index();
        });

        // Existing rows already took the column default, but say it explicitly:
        // the default protects new rows, this covers rows written under an
        // older schema.
        DB::table('all_games')->whereNull('provider_code')->update(['provider_code' => 'utd']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('all_games') || ! Schema::hasColumn('all_games', 'provider_code')) {
            return;
        }

        Schema::table('all_games', function (Blueprint $table) {
            $table->dropIndex(['provider_code']);
            $table->dropColumn('provider_code');
        });
    }
};
