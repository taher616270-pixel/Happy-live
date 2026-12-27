<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_10_01_090000_attribute_agency_target_trigger_row_to_period_start_month touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it right after the feature's own migrations created them (BaseMigrationReplay: a no-op where
 * the tables were there first - every server before the separation, a build with every module on).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_10_01_090000_attribute_agency_target_trigger_row_to_period_start_month', '2022_11_30_034838_create_time_logs_table');
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
