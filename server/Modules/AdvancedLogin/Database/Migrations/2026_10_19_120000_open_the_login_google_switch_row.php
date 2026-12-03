<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Google sign-in's app switch is the app_features row 'login_google'. feature:install creates it (closed), but a server whose
 * users already signed in with Google before this was an add-on never ran feature:install, so it has no row; a missing row means
 * open on both sides yet cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for those users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed) is never touched, and running it again changes nothing. Only on a server that HAD Google sign-ups.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('users') || ! Schema::hasColumn('users', 'google_id')) {
            return;
        }

        $had = DB::table('users')->whereNotNull('google_id')->where('google_id', '!=', '')->exists();
        if (! $had) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Google Login Feature',
            'slug' => 'login_google',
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
