<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/Mall/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'mykeep' => 'varchar(255) DEFAULT NULL COMMENT \'غرفتي المفضلة\'',
                'is_gold_id' => 'tinyint(3) unsigned DEFAULT 0',
                'image_color_id' => 'bigint(20) DEFAULT 0',
                'color_id' => 'varchar(255) DEFAULT NULL',
            ],
            [
                'idx_users_image_color_id' => '(`image_color_id`)',
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
