<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * agency_rewards.available_quantity is the stock an agency has left to hand out,
 * and it was a SIGNED int. Nothing in the database stopped it going below zero.
 *
 * The service has since been put under a row lock and a conditional decrement,
 * which closes the race that got it there. This closes the other half: a stock
 * that cannot be negative should not be storable as negative. A guard in one
 * service is a guard for one caller; a guard in the column is a guard for every
 * caller, including the next one nobody has written yet.
 *
 * Measured -2 on a live path before the service fix.
 *
 * REFUSES rather than clamps. A negative stock means prizes were handed out that
 * the agency did not have, and deciding what the number should be instead is a
 * decision about an agency's balance - not one a migration makes on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agency_rewards') || ! Schema::hasColumn('agency_rewards', 'available_quantity')) {
            return;
        }

        $negative = DB::table('agency_rewards')->where('available_quantity', '<', 0)->count();

        if ($negative > 0) {
            throw new RuntimeException(
                "agency_rewards holds {$negative} row(s) with a negative available_quantity. "
                . 'Each one is stock an agency handed out but never had. Making the column '
                . 'unsigned would silently turn those into very large positive numbers, so '
                . "this refuses instead. Review them first:\n"
                . '  SELECT id, agency_id, quantity, available_quantity FROM agency_rewards WHERE available_quantity < 0;'
            );
        }

        DB::statement('ALTER TABLE `agency_rewards` MODIFY `available_quantity` INT UNSIGNED NOT NULL');
    }

    public function down(): void
    {
        if (Schema::hasTable('agency_rewards') && Schema::hasColumn('agency_rewards', 'available_quantity')) {
            DB::statement('ALTER TABLE `agency_rewards` MODIFY `available_quantity` INT NOT NULL');
        }
    }
};
