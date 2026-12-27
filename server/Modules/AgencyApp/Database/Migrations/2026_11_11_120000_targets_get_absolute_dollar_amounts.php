<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's pricing model (2026-11-11): a tier pays each party an absolute
 * dollar amount - host_usd, agency_usd, bd_usd - never a percentage and no
 * app share. Additive: the percentage columns stay as history and are no
 * longer read for pricing; a tier with host_usd NULL is a legacy row that
 * pays nothing until it is re-entered with amounts (see TierAmounts).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('targets')) {
            return;
        }

        Schema::table('targets', function (Blueprint $table) {
            foreach (['host_usd', 'agency_usd', 'bd_usd'] as $column) {
                if (! Schema::hasColumn('targets', $column)) {
                    $table->decimal($column, 20, 4)->nullable()->after('db_percentage');
                }
            }
        });
    }

    public function down(): void
    {
        // additive: the columns stay
    }
};
