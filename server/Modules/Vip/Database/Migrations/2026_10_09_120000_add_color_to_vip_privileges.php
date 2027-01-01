<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #735: a behaviour privilege (the coloured name) carries ONE fixed colour on its VIP-level link instead of on a ware.
 * vip_privileges is a 16-row table; the column is added with ALGORITHM=INSTANT (it fails rather than copy), no ->change().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vip_privileges') || Schema::hasColumn('vip_privileges', 'color')) {
            return;
        }

        DB::statement('ALTER TABLE `vip_privileges` ADD COLUMN `color` VARCHAR(9) NULL, ALGORITHM=INSTANT');
    }

    public function down(): void
    {
        if (Schema::hasColumn('vip_privileges', 'color')) {
            DB::statement('ALTER TABLE `vip_privileges` DROP COLUMN `color`');
        }
    }
};
