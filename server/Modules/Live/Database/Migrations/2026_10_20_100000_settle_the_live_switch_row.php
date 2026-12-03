<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The live feature's app switch is the app_features row 'live'. Before the feature became a module there was no such row (the
 * only switch was the live_status setting), and an absent row reads as OPEN, so a server that already runs the app must keep
 * live open and a fresh install must start CLOSED until the owner opens it (feature:open).
 *
 * The two are told apart by what the server holds, never by a batch number: a server with any room, or any live tap total or
 * unique-viewer row, is a running server. Insert-if-missing: an existing row, open or closed, is the owner's and is never touched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('app_features')->where('slug', 'live')->exists()) {
            return;
        }

        $running = DB::table('rooms')->exists()
            || DB::table('live_tap_totals')->exists()
            || DB::table('live_session_viewers')->exists();

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Live Feature',
            'name_ar' => 'ميزة البث المباشر',
            'slug' => 'live',
            'status' => $running ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
