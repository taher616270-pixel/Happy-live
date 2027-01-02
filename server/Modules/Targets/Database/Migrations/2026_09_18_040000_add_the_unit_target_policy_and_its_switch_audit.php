<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The UNIT target's policy and the
 * audit of the app-wide switch between the two target systems. Counting and
 * payouts come in a later migration; nothing here reads a diamond or moves money.
 *
 * TWO TABLES, BOTH INSERT-ONLY.
 *
 * unit_target_policies is a version history, not a settings row. A policy
 * decides what a host, their agency and their BD are paid per unit, so the
 * question a payout must be able to answer forever is "which numbers were in
 * force at the moment this unit was completed" - and an UPDATE of the single
 * row that holds them erases that answer for every unit already paid. Each edit
 * therefore inserts a new version with its own effective_from, and the engine
 * picks the version whose effective_from is the latest one at or before the
 * instant it is pricing. Modules\Targets\Entities\UnitTargetPolicy refuses an update and a
 * delete outright.
 *
 * unit_target_system_changes is the same argument for the switch: which system
 * ("عادي" / tiered, or "وحدات" / unit) was live is a money-relevant fact, and
 * the setting row alone only ever remembers the current answer.
 *
 * MONEY IS DECIMAL. unit_amount is DECIMAL(20,4), the scale user_sallaries
 * already pays in (sallary / agency_sallary / dB / app_profit are all
 * decimal(20,4) and deliberately uncast, so bcmath scale-4 arithmetic in
 * WalletHelper stays exact). A float here would put binary drift underneath
 * every unit ever paid.
 *
 * The percentages are DECIMAL(5,2) and are a share OF THE HOST'S AMOUNT, not of
 * a dollar the four actors split - that is the tiered system's shape (targets:
 * usd + agency_share + db_percentage + app_profit_percentage = 100). Under the
 * unit system the host's payout is fixed first and the agency and the BD hang off it, so the three can, and normally do, sum past 100. Nothing here
 * validates them against each other for that reason; the bounds that do hold
 * (0..100 each, unit_diamonds and unit_amount above zero, effective_from never
 * in the past) live in the model, where every writer passes.
 *
 * No CHECK constraints: the databases are MySQL 5.7/8 and MariaDB
 * mixes, where 5.7 parses and silently ignores them - a guard that exists on
 * some clients and not others is worse than one stated in one place in PHP.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('unit_target_policies')) {
            Schema::create('unit_target_policies', function (Blueprint $table) {
                $table->bigIncrements('id');
                // Diamonds a host must receive, from any source, to complete
                // one unit.
                $table->unsignedBigInteger('unit_diamonds');
                // USD the HOST is paid for one completed unit.
                $table->decimal('unit_amount', 20, 4);
                // Percentage OF THE HOST'S AMOUNT, for the agency and the BD.
                $table->decimal('agency_percent', 5, 2);
                $table->decimal('bd_percent', 5, 2);
                // When this version starts pricing units. Never in the past -
                // see UnitTargetPolicy::guardInvariants().
                $table->dateTime('effective_from');
                // admin_users.id (int unsigned) - the platform admin who saved
                // this version. Nullable for a version written by a command.
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();

                // The engine's only read: the latest version at or before an
                // instant. Descending so that lookup is a single index seek.
                $table->index(['effective_from', 'id'], 'idx_unit_target_policies_effective');
            });
        }

        if (! Schema::hasTable('unit_target_system_changes')) {
            Schema::create('unit_target_system_changes', function (Blueprint $table) {
                $table->bigIncrements('id');
                // Null on the first recorded change: before it, the app had
                // only ever run the tiered system.
                $table->string('from_system', 16)->nullable();
                $table->string('to_system', 16);
                $table->unsignedInteger('changed_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_target_system_changes');
        Schema::dropIfExists('unit_target_policies');
    }
};
