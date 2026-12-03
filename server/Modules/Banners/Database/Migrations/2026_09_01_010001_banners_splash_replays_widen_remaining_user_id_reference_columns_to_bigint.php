<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_09_01_010000_widen_remaining_user_id_reference_columns_to_bigint touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it, on this feature's tables only, right after the feature's own migrations created them
 * (BaseMigrationReplay: a no-op where the tables were there first - every server before the separation, a build with every module on).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_09_01_010000_widen_remaining_user_id_reference_columns_to_bigint', '2022_12_20_132847_create_home_carousels_table');
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
