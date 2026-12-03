<?php

use Illuminate\Database\Migrations\Migration;

/*
 * users.appear_charger_agency (1 = the owner of a charge agency is listed to the buyers) is read by this feature's agent picker
 * (POST /api/agencies/search-agent) and written by its agent card, so the feature makes sure the column exists even when the agencies
 * feature (which declares it too) is not installed. A server that has it keeps it as it is; the definition is the one every server ends
 * up with. Without the column the picker answers 500 "Unknown column".
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add(
            ['appear_charger_agency' => 'tinyint(1) NOT NULL DEFAULT 1'],
        );
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
