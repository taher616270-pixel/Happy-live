<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/AdvancedLogin/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'google_id' => 'varchar(255) DEFAULT NULL',
                'huawei_id' => 'text DEFAULT NULL',
                'facebook_id' => 'varchar(255) DEFAULT NULL',
                'apple_id' => 'longtext DEFAULT NULL',
            ],
            [
                'users_google_id_unique' => 'UNIQUE (`google_id`)',
                'users_facebook_id_unique' => 'UNIQUE (`facebook_id`)',
                'idx_users_apple_id' => '(`apple_id`(191))',
                'idx_users_huawei_id' => '(`huawei_id`(191))',
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
