<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The ranking feature's app switch is the app_features row 'ranking'. feature:install creates it (closed), but every server
 * that has the ranking before it was a feature never ran feature:install, so it has no row. Today no row means open on both
 * sides (AppFeatureService::isEnable, app-check's `features`, the app's AppFeatures), but a missing row cannot be seen or
 * switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed, whatever its name) is never touched, and running it again changes nothing.
 *
 * Only when the module is ALREADY ON: that is a server that had the ranking (or a new server whose default is on). In
 * feature:install's own run the module is still off while its migrations run (the installer passes the folder explicitly and
 * switches the module on afterwards), and the install must create the row CLOSED (the owner opens it with feature:open), so this
 * stays out of it. The ranking has no table of its own to tell the two by.
 */
return new class extends Migration {
    public function up(): void
    {
        // modules_statuses.json as plain data: a migration runs with nothing but the database and this file (--migrate-first ships migrations alone)
        $statuses = json_decode((string) @file_get_contents((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'))), true);
        if (! is_array($statuses) || empty($statuses['Ranking'])) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Ranking Feature',
            'slug' => 'ranking',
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
