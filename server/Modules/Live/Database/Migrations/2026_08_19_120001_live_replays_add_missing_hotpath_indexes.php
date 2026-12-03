<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_08_19_120000_add_missing_hotpath_indexes touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it, on this feature's tables only, right after the feature's own migrations created them
 * (BaseMigrationReplay: a no-op where the tables were there first - every server before the separation, a build with every module on).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_08_19_120000_add_missing_hotpath_indexes', '2026_06_11_230000_create_live_tap_totals_table');
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
