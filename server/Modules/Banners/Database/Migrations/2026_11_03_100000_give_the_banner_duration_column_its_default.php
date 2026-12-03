<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * home_carousels.input (the banner's duration) is NOT NULL, and 2025_10_12_071245 changed it to a decimal without a default, so a row
 * written without a duration (a fixture, an import, a script) was refused by the database although the model's own default is 0.
 * The column gets that default (ALTER COLUMN ... SET DEFAULT: the type and the values already in it are not touched or rewritten). Idempotent. Not reversible (a default has nothing to undo).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('home_carousels') || ! Schema::hasColumn('home_carousels', 'input')) {
            return;
        }

        DB::statement('ALTER TABLE `home_carousels` ALTER COLUMN `input` SET DEFAULT 0');
    }

    public function down(): void
    {
    }
};
