<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The unpaid carry a switch away from the unit system hands back to the
 * tiered engine, dated the day of the RETURN.
 *
 * THE RULE: the remainder is never lost. A carry - diamonds the unit engine
 * counted but never turned into a paid unit - used to be returned by
 * REDUCING unit_target_diamond_offsets on the days the diamonds originally
 * arrived, newest first. That only pays anything if a tiered window
 * CONTAINING those original days is swept again, and the whole reason a
 * switch back is happening is that the unit system has been live since
 * then - the window those days belong to is either the one this same job
 * is settling right now (tiered -> unit, unrelated) or, for unit -> tiered,
 * a window that is CLOSED, because closing it is exactly what starting the
 * unit count did. Measured: 900 diamonds carried under a 1000-diamond unit,
 * a week (or a month) later the switch goes back to tiered, and the carry
 * is returned to days inside a window nothing will ever re-sweep - wallet
 * 0.00, forever, on any period length, not only sub-monthly (an earlier
 * version of this comment claimed monthly was safe; measured 2026-09-24: a
 * carry returned to August after the switch happens in September is the
 * identical shape, one calendar boundary instead of one week boundary).
 *
 * SO: the carry is credited to TODAY, not to the days it came from. Today is
 * always inside whatever window is open the instant this runs, on any
 * period length, so the very next tiered sweep sees it and pays it - never
 * an already-closed window, because there cannot be one that ends after
 * today.
 *
 * WHY A SEPARATE TABLE FROM unit_target_diamond_offsets, NOT A NEGATIVE ROW
 * IN IT. That table is SUBTRACTED from a window's raw diamond total, and
 * HostEarningsService::netDiamondsForWindow() treats an already-negative
 * accounted-for figure as corruption and refuses to let it INFLATE anything (a blanket max(0, ...) there once
 * silently repaired a real negative counter). A negative offset dated today
 * would fall into exactly that guard and be ignored, not added. This table
 * is ADDED to the raw total instead, the same shape in reverse, so the two
 * amounts are never in the same column pulling in opposite directions.
 *
 * SAME SHAPE AS unit_target_diamond_offsets (2026_09_18_120000): day-grained,
 * per host, per agency, signed for the same reason (a bookkeeping mistake
 * must be a readable negative, not MySQL 1264), zero blast radius on an
 * install that never returns a carry.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unit_target_returned_carries')) {
            return;
        }

        Schema::create('unit_target_returned_carries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agency_id')->default(0);
            $table->date('credited_date');
            $table->bigInteger('diamonds')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'agency_id', 'credited_date'], 'uq_unit_target_returned_carries_day');
            // The engine's only read: the sum over a window, for one host in
            // one agency. Covering, so it never touches the table itself.
            $table->index(['user_id', 'agency_id', 'credited_date', 'diamonds'], 'idx_unit_target_returned_carries_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_target_returned_carries');
    }
};
