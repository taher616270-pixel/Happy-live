<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/Levels/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'sub_sender_level' => 'bigint(20) DEFAULT 0',
                'sub_receiver_level' => 'bigint(20) DEFAULT 0',
                'sub_sender_num' => 'bigint(20) DEFAULT 0',
                'sub_receiver_num' => 'bigint(20) DEFAULT 0',
                'monthly_diamond_send' => 'bigint(20) NOT NULL DEFAULT 0',
                'total_diamond_send' => 'bigint(20) NOT NULL DEFAULT 0',
                'total_diamond_received' => 'bigint(20) NOT NULL DEFAULT 0',
                'sender_level' => 'int(11) NOT NULL DEFAULT 0',
                'received_level' => 'int(11) NOT NULL DEFAULT 0',
            ],
            [
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
