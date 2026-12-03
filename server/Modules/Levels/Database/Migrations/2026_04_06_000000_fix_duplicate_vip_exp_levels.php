<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Was: set the exp of sender levels 23-29 and 31-35 of the demo ladder to fixed numbers. It wrote the exp of levels, in a ladder the feature no longer
 * ships (owner 2026-11-05: the levels come in empty, the admin owns every number of them). It does nothing now, on up and on down; the file stays so
 * the `migrations` row of every server that already ran it keeps matching a file.
 */
class FixDuplicateVipExpLevels extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
}
