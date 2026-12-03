<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * charges.rate_n (coins per 1 USD at the moment of the charge, DECIMAL(20,6)) and charges.fee_percent: the price a charge was made at is
 * written ON the row from now on, so a report reads what was true then, not what the rate is today. Both nullable and add-only: the old rows
 * keep NULL (they are not guessed), nothing reads them for a decision yet. Idempotent; a column that is already there is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charges')) {
            return;
        }
        $parts = [];
        if (! Schema::hasColumn('charges', 'rate_n')) {
            $parts[] = 'ADD COLUMN rate_n DECIMAL(20,6) NULL DEFAULT NULL';
        }
        if (! Schema::hasColumn('charges', 'fee_percent')) {
            $parts[] = 'ADD COLUMN fee_percent DECIMAL(5,2) NULL DEFAULT NULL';
        }
        if ($parts !== []) {
            DB::statement('ALTER TABLE charges ' . implode(', ', $parts));
        }
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
