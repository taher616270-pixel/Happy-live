<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app switch of the themes look is the app_features row 'themes'. feature:install creates it CLOSED on an empty server; a server
 * that was already live before this was a feature never ran feature:install and has no row, so the panel's app-features screen
 * cannot show it (a missing row means open on both sides).
 *
 * This puts the row there, OPEN, on a server that already has users, so nothing changes for it and the owner can see and close the
 * switch. Insert-if-missing: a row that exists (open or closed) is never touched, and running it again changes nothing. An empty
 * server gets no row from here: feature:install makes it, closed, until the owner opens it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('users') || ! DB::table('users')->exists()) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Themes Feature',
            'name_ar' => 'ميزة الثيمات',
            'slug' => 'themes',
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
