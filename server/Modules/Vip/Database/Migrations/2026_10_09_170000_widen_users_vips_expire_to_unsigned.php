<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #732: users_vips.expire was a signed INT (last second: 2038-01-19), so a VIP that waits unactivated in the bag and starts late
 * was cut at that wall and the member lost paid days. It becomes INT UNSIGNED (2106-02-07), the same as packs.expire.
 * Widening never changes a stored value. Idempotent: an already-unsigned column is left alone.
 * Deploy note: users_vips is a user table - the ALTER copies it, so run it in a maintenance window.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users_vips') || ! Schema::hasColumn('users_vips', 'expire')) {
            return;
        }

        $type = (string) (DB::selectOne(
            'SELECT COLUMN_TYPE AS ct FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['users_vips', 'expire']
        )->ct ?? '');

        if ($type === '' || str_contains(strtolower($type), 'unsigned')) {
            return;
        }

        // a negative end cannot live in an UNSIGNED column, and a lenient engine would turn it into 0 - which reads as a VIP that never ends.
        // Stop with a clear error and let a person look at those rows first.
        $negative = (int) DB::table('users_vips')->where('expire', '<', 0)->count();
        if ($negative > 0) {
            throw new \RuntimeException("users_vips has {$negative} row(s) with expire < 0; fix them before widening the column (0 would mean a VIP for ever).");
        }

        DB::statement('ALTER TABLE `users_vips` MODIFY `expire` INT UNSIGNED NULL DEFAULT NULL');
    }

    public function down(): void
    {
        // not narrowed back: a value past 2038 would be cut
    }
};
