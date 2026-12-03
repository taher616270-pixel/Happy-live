<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/Wallet/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'coin_balance' => 'bigint(20) DEFAULT 0 COMMENT \'رصيد الماس\'',
                'is_leader' => 'tinyint(1) DEFAULT 0',
                'is_sign' => 'tinyint(1) DEFAULT 0',
                'img_1' => 'varchar(255) DEFAULT NULL',
                'points' => 'int(10) unsigned DEFAULT 0 COMMENT \'غرفتي المفضلة\'',
                'total_points' => 'int(11) NOT NULL DEFAULT 0',
            ],
            [
            ],
            [
                'coin_balance' => 'coins',
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
