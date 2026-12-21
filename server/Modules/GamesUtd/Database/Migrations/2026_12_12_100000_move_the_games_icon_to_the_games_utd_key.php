<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The games icon of the app was the key `games.menu.icon` while the games were a feature of their own; inside UTD Games (2.3.0) it is
 * `games_utd.menu.icon` (an icon key starts with the feature's slug). A picture the admin uploaded for the old key moves to the new key, so the
 * app keeps showing it. A server that already has a row of the new key keeps that row and the old one is left as it is; nothing is deleted.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_icons') || DB::table('app_icons')->where('key', 'games_utd.menu.icon')->exists()) {
            return;
        }
        DB::table('app_icons')->where('key', 'games.menu.icon')->update(['key' => 'games_utd.menu.icon']);
        \Illuminate\Support\Facades\Cache::forget('app_icons.uploads'); // AppIcons::uploads() keeps the rows forever
    }

    public function down(): void
    {
        // nothing to undo: the picture is the admin's, under the key the app reads
    }
};
