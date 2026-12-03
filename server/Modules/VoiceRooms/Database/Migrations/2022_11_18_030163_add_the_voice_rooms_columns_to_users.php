<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/VoiceRooms/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'online_time' => 'int(10) unsigned DEFAULT NULL',
                'lat' => 'varchar(255) DEFAULT NULL',
                'long' => 'varchar(255) DEFAULT NULL',
            ],
            [
                'idx_users_lat_long' => '(`lat`,`long`)',
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
