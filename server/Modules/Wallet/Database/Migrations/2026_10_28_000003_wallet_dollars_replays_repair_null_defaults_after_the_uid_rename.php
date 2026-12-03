<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_10_28_000002_repair_null_defaults_after_the_uid_rename touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it right after the feature's own migrations created them (BaseMigrationReplay: a no-op where
 * the tables were there first - every server before the separation, a build with every module on).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_10_28_000002_repair_null_defaults_after_the_uid_rename', '2024_05_13_073906_create_usd_transfers_table');
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
