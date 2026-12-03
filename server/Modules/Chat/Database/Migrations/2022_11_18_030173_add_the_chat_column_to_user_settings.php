<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsTableColumns.php');
        \Database\Migrations\Support\AddsTableColumns::add('user_settings', [
            'hide_chat' => 'tinyint(1) NOT NULL DEFAULT 1',
        ]);
    }

    public function down(): void
    {
    }
};
