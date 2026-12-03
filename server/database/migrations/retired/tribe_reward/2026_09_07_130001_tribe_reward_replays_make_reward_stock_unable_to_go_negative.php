<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The base migration 2026_09_07_130000_make_reward_stock_unable_to_go_negative touches this feature's tables too. A base installed alone ran it before
 * those tables existed; this replays it, on this feature's tables only, right after the feature's own migrations created them
 * (BaseMigrationReplay: a no-op where the tables were there first - every server before the separation, a build with every module on).
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_09_07_130000_make_reward_stock_unable_to_go_negative', '2025_07_27_105113_create_tribe_periods_table');
    }

    public function down(): void
    {
        // nothing: the base migration's own down() undoes it
    }
};
