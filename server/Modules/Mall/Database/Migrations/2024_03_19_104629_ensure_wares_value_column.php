<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * wares.value is read by the base (WareObserver, the special-id unique key migration 2026_08_19_120000), so the base creates it until the special-id port moves those readers out; it used to come only from Modules/SpecialId.
 * Idempotent: a server that already has the column (every server that ran the module's original migration) is untouched.
 * Dated right after that original so a fresh install with the feature on still gets the column from the feature first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('wares', 'value')) {
            return;
        }

        Schema::table('wares', function (Blueprint $table) {
            $table->string('value')->nullable();
        });
    }

    public function down(): void
    {
        // the column outlives this migration: other base code reads it
    }
};
