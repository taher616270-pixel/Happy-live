<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that this feature owns (Modules/AgencyApp/Database/users-columns.json), added with the definition they end up with after the
 * whole migration history (a base installed alone has none of them). A server that has them already keeps them as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            [
                'diamond_balance' => 'bigint(20) unsigned DEFAULT 0 COMMENT \'رصيد كوين\'',
                'is_host' => 'tinyint(3) unsigned DEFAULT 0',
                'whatsapp' => 'varchar(255) DEFAULT NULL',
                'old_usd' => 'decimal(20,4) NOT NULL DEFAULT 0.0000',
                'target_usd' => 'decimal(20,4) NOT NULL DEFAULT 0.0000',
                'target_token_usd' => 'decimal(20,4) NOT NULL DEFAULT 0.0000',
                'is_manger' => 'tinyint(1) NOT NULL DEFAULT 0',
                'earnings_transfer_enabled' => 'tinyint(1) NOT NULL DEFAULT 0',
                'target_earning_needs_update' => 'tinyint(1) NOT NULL DEFAULT 0',
                'is_bd' => 'tinyint(1) NOT NULL DEFAULT 0',
                'scale' => 'int(10) unsigned DEFAULT 0 COMMENT \'معدل الدوران مقسم إلى نسبة وحدة (٪)\'',
            ],
            [
            ],
            [
                'diamond_balance' => 'di',
                'earnings_transfer_enabled' => 'transfer_salary',
                'target_earning_needs_update' => 'salary_is_updated',
            ],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
