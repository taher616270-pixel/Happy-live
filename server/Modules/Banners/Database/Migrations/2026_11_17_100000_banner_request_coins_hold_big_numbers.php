<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Big numbers (owner rule 2026-11-16): a value of coins holds up to 9x10^15 (a client may set $1 = 50 million coins).
 * `superadmin_banner_requests.coins_deducted` (what a country paid for a placement) was a 32 bit `int`. It widens to `bigint`, still NOT NULL with
 * its default of 10. A server whose table has rows keeps `id` and `coins_deducted` first in `superadmin_banner_requests_backup_20261117` (no backup for an
 * empty table), and down() narrows the column back only when every value fits (a value that does not is left in the backup and the column stays wide).
 * Safe to run again: a column that is already wide is not touched.
 */
return new class extends Migration {
    private const BACKUP = 'superadmin_banner_requests_backup_20261117';

    public function up(): void
    {
        if (! Schema::hasTable('superadmin_banner_requests') || ! Schema::hasColumn('superadmin_banner_requests', 'coins_deducted')) {
            return;
        }
        if (! Schema::hasTable(self::BACKUP) && DB::table('superadmin_banner_requests')->exists()) {
            DB::statement('CREATE TABLE `superadmin_banner_requests_backup_20261117` AS SELECT `id`, `coins_deducted` FROM `superadmin_banner_requests`');
        }
        DB::statement('ALTER TABLE `superadmin_banner_requests` MODIFY `coins_deducted` BIGINT NOT NULL DEFAULT 10');
    }

    public function down(): void
    {
        if (! Schema::hasTable('superadmin_banner_requests') || ! Schema::hasColumn('superadmin_banner_requests', 'coins_deducted')) {
            return;
        }
        if (DB::table('superadmin_banner_requests')->where('coins_deducted', '>', 2147483647)->orWhere('coins_deducted', '<', -2147483648)->exists()) {
            return;
        }
        DB::statement('ALTER TABLE `superadmin_banner_requests` MODIFY `coins_deducted` INT NOT NULL DEFAULT 10');
    }
};
