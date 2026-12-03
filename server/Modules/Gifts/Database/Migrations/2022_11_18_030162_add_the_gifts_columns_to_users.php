<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/Gifts/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'room_coins' => 'bigint(20) unsigned DEFAULT 0 COMMENT \'ايرادات الغرفة كوين\'',
                'flowers' => 'bigint(20) unsigned DEFAULT 0 COMMENT \'زهور\'',
                'flowers_value' => 'decimal(20,4) DEFAULT 0.0000 COMMENT \'قيمة الزهور\'',
                'gold' => 'decimal(20,4) DEFAULT 0.0000 COMMENT \'ذهب\'',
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
