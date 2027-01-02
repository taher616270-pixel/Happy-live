<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which of a host's diamonds have already been paid for in dollars by the unit
 * engine.
 *
 * THE PROBLEM THIS SOLVES. Both engines score the SAME diamonds.
 * UpdateUserWhenSendGift keeps writing monthly_diamond_receives while the unit
 * system is live, and it has to - the app's rankings, reports and host screens
 * all read that counter, and a counter that stops moving for a month is a
 * different bug in ten places. So when the switch goes back to tiered,
 * HostEarningsService scores the window off a monthly total that includes
 * everything the unit engine already settled, and pays the tier that total
 * reaches ON TOP of the units. Measured on a two-tier ladder: 120k tiered pays
 * 70.00, 100k more under the unit system pays 1000.00 in units, and the first
 * tiered sweep after the switch back pays another 70.00 because the shared
 * counter now reads 220k and clears the 200k tier. The agency's share doubles
 * with it.
 *
 * WHAT IS STORED: the diamonds the unit engine COUNTED, per host, per agency,
 * per day. HostEarningsService subtracts the sum over its window, so a tiered
 * window only ever scores diamonds that were never paid as units.
 *
 * COUNTED, NOT PAID. A host may be carrying a remainder the unit engine has not
 * turned into a unit yet. Those diamonds stay with the unit counter - the rule is that the remainder is never lost - so they are excluded from
 * the tiered window too. Letting the tiered engine score them would mean paying
 * for them twice the moment the carry completes.
 *
 * WRITTEN AT ACCRUAL, NOT AT THE SWITCH. The other way was to record a baseline when SettleTargetSystemSwitch handles unit -> tiered. Keeping it
 * incremental is the same answer and stronger in three ways: it cannot be lost
 * when unit_target_accruals is pruned, it needs no pass over every host of
 * every agency at the moment of a flip, and it is exact per day, which is what
 * a sub-monthly tiered window needs - a (month, year) baseline cannot answer
 * "the diamonds already paid as units inside THIS week".
 *
 * PER DAY, AND WHY THAT IS HONEST. Agency target windows are day-aligned
 * (AgencyTargetPeriod), so a day is the finest grain any reader asks for. A
 * reversal is booked against the day it happens rather than the day the
 * diamonds arrived, which is the same convention every other correction in this
 * codebase uses; over a month - the window the tiered engine actually reads -
 * the two are identical.
 *
 * PER AGENCY. A host who moves takes their unit counter with them (it is per
 * host, for life) but NOT this: what agency A's units already paid for must not
 * shrink the window the host earns at agency B.
 *
 * SIGNED, for the reason every other running total of the unit engine is signed: a
 * bookkeeping mistake has to be a readable negative number, not MySQL 1264 on
 * every sweep forever.
 *
 * ZERO BLAST RADIUS. An install that never turns the unit system on never gets
 * a row here, and the subtraction is then exactly zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unit_target_diamond_offsets')) {
            return;
        }

        Schema::create('unit_target_diamond_offsets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agency_id')->default(0);
            $table->date('offset_date');
            $table->bigInteger('diamonds')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'agency_id', 'offset_date'], 'uq_unit_target_offsets_day');
            // The engine's only read: the sum over a window, for one host in
            // one agency. Covering, so it never touches the table itself.
            $table->index(['user_id', 'agency_id', 'offset_date', 'diamonds'], 'idx_unit_target_offsets_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_target_diamond_offsets');
    }
};
