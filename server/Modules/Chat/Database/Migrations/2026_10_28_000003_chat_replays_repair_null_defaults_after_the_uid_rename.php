<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/BaseMigrationReplay.php');
        \Database\Migrations\Support\BaseMigrationReplay::replay('2026_10_28_000002_repair_null_defaults_after_the_uid_rename', '2022_11_18_030165_add_the_chat_columns_to_users');
    }

    public function down(): void
    {
    }
};
