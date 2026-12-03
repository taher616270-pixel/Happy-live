<?php

use Illuminate\Database\Migrations\Migration;

/**
 * DEAD MIGRATION - kept only because it is recorded as run on every host.
 *
 * WHAT IT WAS MEANT TO DO
 *   Add home_carousels.duration (unsignedBigInteger, nullable) and
 *   home_carousels.form (integer, nullable). Both lines shipped commented out
 *   inside an otherwise-live Schema::table() closure, so the migration opened a
 *   blueprint, added nothing to it, and returned.
 *   2023_11_15_162541 and 2023_11_16_093716 are byte-identical duplicates of
 *   each other - the second was a re-attempt that shipped equally commented.
 *
 * MEASURED GAP, read-only on all five live databases 2026-09-15
 *   Recorded as run on all five (batch 5). Both columns ARE present on all five
 *   - duration bigint unsigned, form int - but they came from
 *   2026_08_07_000000_add_form_and_duration_to_home_carousels, which closed
 *   exactly this hole after fresh installs started failing every banner INSERT
 *   with "Unknown column 'form'". That migration is idempotent
 *   (Schema::hasColumn-guarded) and is the single owner of these two columns.
 *   Nothing left to backfill; no new migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // no-op: see the class docblock. Columns are owned by
        // 2026_08_07_000000_add_form_and_duration_to_home_carousels.
    }

    public function down(): void
    {
        // no-op: up() added nothing. Dropping the columns here would destroy
        // what 2026_08_07_000000 owns and break banner inserts.
    }
};
