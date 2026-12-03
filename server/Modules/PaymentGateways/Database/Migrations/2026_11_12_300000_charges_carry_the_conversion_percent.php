<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * charges.convert_bp: the conversion percent (basis points of the coin price N) a dollars-to-coins transfer was priced with, written on its row next to
 * charges.rate_n (N itself), so every transfer carries the evidence of the price it was made at. Nullable and add-only: the old rows keep NULL (they are
 * not guessed). Idempotent: a column that is already there is kept. Nothing is read, changed or dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charges') || Schema::hasColumn('charges', 'convert_bp')) {
            return;
        }
        DB::statement('ALTER TABLE charges ADD COLUMN convert_bp INT UNSIGNED NULL DEFAULT NULL');
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
