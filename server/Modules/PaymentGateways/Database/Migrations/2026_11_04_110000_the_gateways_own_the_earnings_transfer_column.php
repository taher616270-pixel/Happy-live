<?php

use Illuminate\Database\Migrations\Migration;

/*
 * users.earnings_transfer_enabled (1 = transfers are blocked) is read by this feature's charge API and written by its row button, so the
 * feature makes sure the column exists even when the agencies feature (which declares it too) is not installed. A server that has it keeps
 * it as it is; the definition is the one every server ends up with. Without the column the charge API refuses every transfer.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            ['earnings_transfer_enabled' => 'tinyint(1) NOT NULL DEFAULT 0'],
            [],
            ['earnings_transfer_enabled' => 'transfer_salary'],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
