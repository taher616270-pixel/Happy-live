<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The column of `admin_users` that this feature owns, added with the definition it ends up with after the whole migration history (a base
 * installed alone has none of it). A server that has it already keeps it as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsTableColumns.php');
        \Database\Migrations\Support\AddsTableColumns::add('admin_users', [
            'earnings_transfer_enabled' => 'tinyint(1) DEFAULT 0',
        ]);
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
