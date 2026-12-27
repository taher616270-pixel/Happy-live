<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The diamonds a host's counter has already been "reset past" by a ladder
 * change (owner's decision, fifth adversarial review, 2026-09-24 - the
 * final wording of "الفترة تتقفل ... والعدّاد يرجع صفر"): once a window is
 * settled and closed under the old ladder, the new ladder must price only
 * diamonds earned FROM THAT INSTANT ON, never the same ones twice.
 *
 * SAME DEVICE AS unit_target_diamond_offsets (2026_09_18_120000), for the
 * same reason: monthly_diamond_receives is not the target engine's private
 * counter, it is THE HOST'S real diamond count - rankings, reports and host
 * screens all read it, untouched, forever. "The counter resets to zero" was
 * the owner's language for the TARGET COMPUTATION, never for erasing a
 * host's real diamond history from every other feature that reads the same
 * row. Coordinator, fifth review, second pass: an offset row here is
 * exactly the unit engine's own solved version of this same problem -
 * reused, not reinvented.
 *
 * PER DAY, PER AGENCY, signed: identical reasoning to
 * unit_target_diamond_offsets's own docblock - a day is the finest grain
 * any window this engine prices ever asks for, an agency change must not
 * let a host's diamonds at the OLD agency shrink a window at a NEW one, and
 * a bookkeeping mistake must be a readable negative number, never a MySQL
 * error on every sweep forever.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('target_ladder_diamond_offsets')) {
            return;
        }

        Schema::create('target_ladder_diamond_offsets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agency_id')->default(0);
            $table->date('offset_date');
            $table->bigInteger('diamonds')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'agency_id', 'offset_date'], 'uq_target_ladder_offsets_day');
            // The engine's only read: the sum over a window, for one host in
            // one agency. Covering, so it never touches the table itself.
            $table->index(['user_id', 'agency_id', 'offset_date', 'diamonds'], 'idx_target_ladder_offsets_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('target_ladder_diamond_offsets');
    }
};
