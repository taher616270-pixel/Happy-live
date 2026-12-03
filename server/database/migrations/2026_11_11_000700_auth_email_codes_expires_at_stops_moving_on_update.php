<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The schema baseline was dumped from MariaDB, which gives the first NOT NULL timestamp of a table an automatic ON UPDATE CURRENT_TIMESTAMP when
     * the table was first made without one. auth_email_codes.expires_at is that column: every UPDATE of a code row (the counted try of EmailCodes::verify,
     * the claim of consume) moved the expiry to "now", so a code died on its first try, a wrong one included.
     *
     * Only the ON UPDATE clause goes; the default and every stored value stay as they are. A raw MODIFY (never ->change(), which rebuilds the
     * column from Blueprint) that restates the column's type, nullability and default, so it reads the same on MySQL 8 and MariaDB.
     * A column that has no ON UPDATE (a server that made the table from a migration, or one this already ran on) is not touched.
     */
    public function up(): void
    {
        if (! Schema::hasTable('auth_email_codes') || ! Schema::hasColumn('auth_email_codes', 'expires_at')) {
            return;
        }

        $column = DB::selectOne(
            'SELECT /*+ MAX_EXECUTION_TIME(10000) */ EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['auth_email_codes', 'expires_at']
        );

        if (! $column || ! str_contains(strtolower((string) ($column->extra ?? '')), 'on update')) {
            return;
        }

        DB::statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    public function down(): void
    {
        // the ON UPDATE clause was the defect; it is not put back
    }
};
