<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The banners-and-splash feature's app switch is the app_features row 'banners_splash'. feature:install creates it (closed),
 * but a server that had the banners before they were a feature never ran feature:install, so it has no row. Today no row means
 * open on both sides, but a missing row cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed) is never touched, and running it again changes nothing.
 *
 * Only on a server that HAD the banners: its tables were created by an earlier batch. In feature:install's own run the tables
 * are created in this same batch, and the install must create the row CLOSED (the owner opens it with feature:open).
 */
return new class extends Migration {
    private const FIRST = '2022_12_20_132847_create_home_carousels_table';

    public function up(): void
    {
        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        if ((int) $createdIn >= (int) DB::table('migrations')->max('batch')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Banners and Splash Feature',
            'slug' => 'banners_splash',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
