<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_05_06_050954_add_performance_indexes_for_chat_and_api', '2023_12_21_162124_create_block_users_table');
    }

    public function down(): void
    {
    }
};
