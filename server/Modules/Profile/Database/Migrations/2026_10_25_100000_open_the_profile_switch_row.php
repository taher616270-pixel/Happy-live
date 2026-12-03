<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The profile feature's app switch is the app_features row 'profile'. feature:install creates it (closed), but a server that had the
 * profile screen before it was a feature never ran feature:install, so it has no row. No row means open on both sides, but a missing
 * row cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row that
 * exists (open or closed, whatever its name) is never touched, and running it again changes nothing.
 *
 * Only on a server that HAD the screen: it still holds the old like table (the base migration 2026_10_25_100001 drops it right after
 * this one, in the same run). On a server the feature is installed on later the base has dropped the table long ago, and the install
 * must create the row CLOSED (the owner opens it with feature:open), so this stays out of it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('profile_user_likes')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Profile Feature',
            'slug' => 'profile',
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
