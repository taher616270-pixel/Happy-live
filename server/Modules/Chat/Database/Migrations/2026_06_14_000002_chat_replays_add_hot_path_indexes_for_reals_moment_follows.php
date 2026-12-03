<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_06_14_000001_add_hot_path_indexes_for_reals_moment_follows', '2023_12_21_162124_create_block_users_table');
    }

    public function down(): void
    {
    }
};
