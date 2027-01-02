<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The payout side of the unified
 * formula (see 2026_09_23_090000's docblock for the policy side).
 *
 * app_unit_amount is the fourth actor's snapshot, parallel to
 * agency_unit_amount/bd_unit_amount - a payout priced under the new
 * host_percent/app_percent formula records what the app earned from it, the
 * same way unit_target_policies now can. Null for every payout that exists
 * today (all priced under the old amount-based policies, which pay the app
 * nothing - that IS the gap this step closes going forward, not something
 * backfilled onto history it did not happen under).
 *
 * target_rate_diamonds_per_usd is the exchange rate the payout was priced at.
 * The old formula never read a rate at all - unit_amount was a fixed dollar
 * figure set directly on the policy. The new formula prices off the diamond's
 * USD value the same way the tiered engine does, so the rate is now part of
 * what makes a payout reproducible; a payout is a single INSERT that is never
 * revisited, so recording the rate here is the audit trail, not a freeze
 * mechanism the way HostEarningsService's snapshot columns are (there is no
 * later pass of a completed unit to reprice).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('unit_target_payouts')) {
            return;
        }

        Schema::table('unit_target_payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('unit_target_payouts', 'app_unit_amount')) {
                $table->decimal('app_unit_amount', 20, 4)->nullable()->after('bd_unit_amount');
            }

            if (! Schema::hasColumn('unit_target_payouts', 'target_rate_diamonds_per_usd')) {
                $table->decimal('target_rate_diamonds_per_usd', 20, 4)->nullable()->after('app_unit_amount');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('unit_target_payouts')) {
            return;
        }

        Schema::table('unit_target_payouts', function (Blueprint $table) {
            if (Schema::hasColumn('unit_target_payouts', 'app_unit_amount')) {
                $table->dropColumn('app_unit_amount');
            }

            if (Schema::hasColumn('unit_target_payouts', 'target_rate_diamonds_per_usd')) {
                $table->dropColumn('target_rate_diamonds_per_usd');
            }
        });
    }
};
