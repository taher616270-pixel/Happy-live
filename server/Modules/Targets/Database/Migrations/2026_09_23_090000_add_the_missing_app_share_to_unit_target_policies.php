<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unifying the tiered and unit
 * formulas onto one definition: every share is a
 * PERCENTAGE OF THE DIAMOND'S USD VALUE, exactly like `targets`
 * (usd + agency_share + db_percentage + app_profit_percentage = 100), not a
 * percentage of the host's own amount the way agency_percent/bd_percent were
 * defined until now. Proof the old definition was wrong: the example ("host 50%, agency 20%... host 70%, agency 20%, app 10%") only adds
 * up to 100 at all if the base is the diamond value shared by four actors -
 * against the host's own amount as the base, the numbers cannot mean that.
 *
 * THE FOURTH ACTOR WAS MISSING ENTIRELY. unit_target_policies had
 * unit_amount/agency_percent/bd_percent - three shares - against targets'
 * four (adding app_profit_percentage). Every host paid through the unit
 * system paid the app NOTHING, silently, because the column to record an app
 * share never existed. host_percent + app_percent close that gap; together
 * with the existing agency_percent/bd_percent they are the same four shares
 * `targets` has, checked to sum to 100 in the model (UnitTargetPolicy no
 * longer computes app_percent as "whatever agency+bd did not pay themselves
 * off unit_amount" - it is host's own explicit share of the diamond value).
 *
 * NOTHING HERE TOUCHES AN EXISTING ROW. Both new columns are nullable and
 * every row inserted before this migration keeps unit_amount/agency_percent/
 * bd_percent exactly as it was - UnitTargetPolicy is insert-only, so a row
 * that already priced a unit stays historical fact under its own (old,
 * amount-based) definition. UnitTargetLedger::perUnitAmounts() branches on
 * host_percent being null to tell the two shapes apart: a row with it set is
 * priced under the new percentage-of-diamond-value formula; a row without it
 * (every row that exists today, on servers already running) keeps pricing exactly as
 * before, forever.
 *
 * unit_amount BECOMES NULLABLE, not dropped. Panel writers moving to the new
 * shape do not fill it any more (the host's dollar amount is now derived from
 * host_percent and the diamond rate, same as the tiered engine derives
 * target.usd's dollars), but the column still holds every legacy row's real,
 * already-paid figure and dropping it would be a destructive rewrite of paid
 * history for zero benefit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('unit_target_policies')) {
            return;
        }

        Schema::table('unit_target_policies', function (Blueprint $table) {
            if (! Schema::hasColumn('unit_target_policies', 'host_percent')) {
                $table->decimal('host_percent', 5, 2)->nullable()->after('unit_amount');
            }

            if (! Schema::hasColumn('unit_target_policies', 'app_percent')) {
                $table->decimal('app_percent', 5, 2)->nullable()->after('bd_percent');
            }
        });

        Schema::table('unit_target_policies', function (Blueprint $table) {
            $table->decimal('unit_amount', 20, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('unit_target_policies')) {
            return;
        }

        Schema::table('unit_target_policies', function (Blueprint $table) {
            if (Schema::hasColumn('unit_target_policies', 'host_percent')) {
                $table->dropColumn('host_percent');
            }

            if (Schema::hasColumn('unit_target_policies', 'app_percent')) {
                $table->dropColumn('app_percent');
            }
        });
    }
};
