<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * #208: `$table->text(...)->default('')` compiles to a literal
     * `DEFAULT ''`, which MySQL 8 rejects outright — "BLOB, TEXT, GEOMETRY
     * or JSON column 'muted_users' can't have a default value" (measured on
     * 8.0.46, migrate:fresh from scratch, #353's isolated test environment).
     * MariaDB has always allowed it, which is why every existing client that
     * ran this migration already has the column — column exists, NOT NULL,
     * DEFAULT '', utf8mb4_unicode_ci (confirmed against a migrated local DB) —
     * and nothing here may change that end state for them.
     *
     * MySQL 8.0.13+ accepts the same default on TEXT through the (expr)
     * syntax, so a fresh MySQL 8 install reaches the identical structure
     * through `DEFAULT ('')` instead of the bare literal.
     */
    public function up(): void
    {
        if (Schema::hasColumn('rooms', 'muted_users')) {
            return;
        }

        DB::statement("ALTER TABLE `rooms` ADD COLUMN `muted_users` TEXT NOT NULL DEFAULT ('')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('muted_users');
        });
    }
};
