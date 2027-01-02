<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per host per switch of the target system: the queue the settlement
 * works through, and the record of what each host carried across the flip.
 *
 * Written inside UnitTargetSystem::switchTo()'s transaction, so the set of
 * hosts a switch has to settle is fixed at the instant of the switch (T) and
 * never re-derived later from rows another writer may have changed since.
 * SettleTargetSystemSwitch claims rows from it (pending -> done | failed), a
 * newer switch marks the older switch's unworked rows superseded, and the
 * reconciliation pass tops up `carry_diamonds` for diamonds that were still
 * in the increment-diamond queue when the first pass ran.
 *
 * UNIQUE (change_id, user_id): a host is settled once per switch, by
 * construction, whichever worker gets there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_targets__switch_hosts')) {
            return;
        }

        Schema::create('f_targets__switch_hosts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('change_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agency_id')->default(0);
            // to_unit: a tiered window to settle and carry into the unit counter.
            // to_tiered: a unit remainder to hand back to the tiered window.
            $table->string('direction', 16);
            $table->string('state', 16)->default('pending');
            $table->string('period_type', 20)->nullable();
            // The salary row the carry was computed from (to_unit).
            $table->unsignedBigInteger('earning_row_id')->nullable();
            // The price the carry was (and will be) paid at: frozen at T.
            $table->unsignedBigInteger('policy_id')->nullable();
            $table->bigInteger('carry_diamonds')->default(0);
            // The window's net diamonds the carry was last computed from; the
            // reconciliation pass seeds only what has appeared since.
            $table->bigInteger('net_seen')->nullable();
            $table->bigInteger('raw_total_seen')->nullable();
            // The net figure the previous reconciliation pass saw (a delta is
            // seeded only once two consecutive passes agree on it).
            $table->bigInteger('net_previous_pass')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('reconcile_passes')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['change_id', 'user_id'], 'uq_f_targets_switch_hosts_change_user');
            $table->index(['change_id', 'state'], 'idx_f_targets_switch_hosts_change_state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_targets__switch_hosts');
    }
};
