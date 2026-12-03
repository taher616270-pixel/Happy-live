<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Account switching's app switch is the app_features row 'account_switch'. feature:install creates it (closed), but a server that
 * had account switching before it was a feature never ran feature:install, so it has no row. No row means open on both sides, but a
 * missing row cannot be seen or switched in the panel's app-features screen.
 *
 * This puts the row there, OPEN, so nothing changes for the users and the owner can see and close it. Insert-if-missing: a row that
 * exists (open or closed, whatever its name) is never touched, and running it again changes nothing.
 *
 * Only on a server that HAD the feature: its table was created by an earlier batch. In feature:install's own run the table is created
 * in this same batch, and the install must create the row CLOSED (the owner opens it with feature:open), so this stays out of it.
 */
return new class extends Migration {
    private const FIRST = '2024_03_24_165757_create_special_user_accounts_table';

    public function up(): void
    {
        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        if ((int) $createdIn >= (int) DB::table('migrations')->max('batch')) {
            return;
        }

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Account Switch Feature',
            'slug' => 'account_switch',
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
