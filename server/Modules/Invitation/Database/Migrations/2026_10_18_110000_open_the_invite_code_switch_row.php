<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The invitation feature's app switch is the app_features row 'invite_code'. feature:install creates it (closed), but a server
 * that had the invitation before it was a feature never ran feature:install, so it has no row. Today no row means open on both
 * sides (AppFeatureService::isEnable, app-check's `features`, the app's AppFeatures), but a missing row cannot be seen or
 * switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row
 * that exists (open or closed, whatever its name) is never touched, and running it again changes nothing.
 *
 * Only on a server that HAD the invitation: its tables were created by an earlier batch. In feature:install's own run the tables
 * are created in this same batch, and the install must create the row CLOSED (the owner opens it with feature:open), so this
 * stays out of it.
 */
return new class extends Migration {
    private const FIRST = '2023_12_11_142645_create_user_code_invitations_table';

    public function up(): void
    {
        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        if ((int) $createdIn >= (int) DB::table('migrations')->max('batch')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Invite Code Feature',
            'slug' => 'invite_code',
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
