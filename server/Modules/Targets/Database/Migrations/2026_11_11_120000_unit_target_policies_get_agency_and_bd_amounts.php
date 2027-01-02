<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's pricing model (2026-11-11) for the unit system: every N
 * diamonds pay the host unit_amount, the agency agency_amount and the BD
 * bd_amount - absolute dollars, no percentages, no app share. Additive: the
 * percent columns stay as history; a version with agency_amount NULL is a
 * legacy shape that cannot be switched on and prices no unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('unit_target_policies')) {
            return;
        }

        Schema::table('unit_target_policies', function (Blueprint $table) {
            foreach (['agency_amount', 'bd_amount'] as $column) {
                if (! Schema::hasColumn('unit_target_policies', $column)) {
                    $table->decimal($column, 20, 4)->nullable()->after('unit_amount');
                }
            }
        });
    }

    public function down(): void
    {
        // additive: the columns stay
    }
};
