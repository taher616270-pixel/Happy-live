<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UTD Games with coins is an add-on of the games feature and has its own app switch, the app_features row 'games_utd'. It follows
 * the games switch the day it is created: a server whose games are open gets it OPEN (so nothing it has changes, and the provider
 * settings form, which is how a provider is set up, stays reachable), a server whose games are closed or missing gets it CLOSED
 * until the owner opens it (feature:open games_utd). An existing row, open or closed, is never touched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || DB::table('app_features')->where('slug', 'games_utd')->exists()) {
            return;
        }

        $gamesOpen = (int) (DB::table('app_features')->where('slug', 'games')->value('status') ?? 0) === 1;

        DB::table('app_features')->insert([
            'name' => 'UTD Games Feature',
            'name_ar' => 'ألعاب UTD Games',
            'slug' => 'games_utd',
            'status' => $gamesOpen ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
