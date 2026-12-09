<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_10_09_130000_drop_dead_tables_729 touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it right after the feature's own migrations created them (BaseMigrationReplay: a no-op where
 * the tables were there first - every server before the separation, a build with every module on).
 * The backup tables are named by a constant in the feature's migrations, so the replay is told to drop them too.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_10_09_130000_drop_dead_tables_729', '2022_11_18_030161_add_the_agency_app_columns_to_users', ['agency_wallet_balance_backup_2026_08_31']);
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
