<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'chat_id' => 'varchar(255) DEFAULT NULL',
                'unread_count_message' => 'int(11) NOT NULL DEFAULT 0',
            ],
            [
                'users_unread_count_message_index' => '(`unread_count_message`)',
            ],
        );
    }

    public function down(): void
    {
    }
};
