<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tribe_reward add-on's app switch is the app_features row 'tribe_reward'. Until now the add-on had no row of its own (a missing row
 * reads as open). The row is inserted here when it is missing, and an existing row is never touched (its status is the owner's):
 * it takes the status of its parent 'agencies' at this moment, so the day this migration runs nothing opens or closes on a server
 * that runs agencies. On a server that gets the add-on now (its migrations run in this same batch) nothing is inserted here:
 * feature:install creates the row CLOSED.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || DB::table('app_features')->where('slug', 'tribe_reward')->exists()) {
            return;
        }

        // a server that already ran this add-on's migrations in an earlier batch predates the row; an install (this batch ran them
        // too) is left to feature:install, which creates the row CLOSED
        $ran = DB::table('migrations')->where('migration', '2025_07_27_105113_create_tribe_periods_table')->value('batch');
        if ($ran === null || (int) $ran >= (int) DB::table('migrations')->max('batch')) {
            return;
        }

        $parent = DB::table('app_features')->where('slug', 'agencies')->value('status');

        DB::table('app_features')->insertOrIgnore([
            'name' => 'Tribe Reward Feature',
            'name_ar' => 'مكافآت القبائل',
            'slug' => 'tribe_reward',
            'status' => $parent === null ? 1 : (int) $parent,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
