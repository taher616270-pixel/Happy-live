<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Nothing to do any more (11-10). This migration used to call PrivilegeKinds::sync() so that the rows of the registered privilege kinds were
 * made and their blank titles filled at deploy time. The kinds are what the installed features register while the application boots, so a
 * migration cannot name them without calling application code. Every reader of vip_privileges now goes through PrivilegeKinds::query(), which
 * runs the same sync() before it reads (the app's VIP list, the level form, the grids, the settings), so the rows are made the first time
 * anything asks for them. Tests/Feature/Privileges/PrivilegeRowsAreMadeOnFirstReadTest proves it on a database nobody opened the panel of.
 */
return new class extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
