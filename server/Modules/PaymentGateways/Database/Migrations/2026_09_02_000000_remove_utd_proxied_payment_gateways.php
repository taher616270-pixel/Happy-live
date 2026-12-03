<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner directive 2026-09-02: remove the two payment gateways that routed
 * through a UTD-owned backend.
 *
 * `utd_fawry` and `utd_paymob` initialised payment through
 * services.utd_fawry.utd_url / services.utd_paymob.utd_url — a UTD host — so a
 * customer's own install depended on our infrastructure to take money. That is
 * the opposite of what a white-label product sells. Fawry itself stays: the
 * `fawry` method goes straight to Fawry through FawryPaymentServiceV2, which
 * never touched utd_url.
 *
 * Safe to remove on every installation: `is_utd_fawry_active` and
 * `is_utd_paymob_active` do not exist in `settings` on the demo or any of the
 * three customer databases (so validateGateway could never pass), and
 * coin_logs holds zero rows with either method. Checked on all four before
 * this shipped.
 *
 * The rows are CLOSED (status 0), never deleted (owner decision 2026-11-13: nothing a running
 * server holds is deleted; this migration used to delete the rows and their settings with no
 * backup). A closed gateway is not offered to a buyer, which is what the directive wants, and
 * nothing is lost. Editing a migration that already ran is normally a follow-up migration
 * instead; here there is nothing to give back on a server that ran the old version (it kept no
 * backup), so the edit protects only the servers that have not run it yet. Its settings stay too.
 */
return new class extends Migration
{
    private const TYPES = ['utd_fawry', 'utd_paymob'];

    public function up(): void
    {
        $ids = DB::table('payment_coins')->whereIn('type', self::TYPES)->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('payment_coins')->whereIn('id', $ids)->update(['status' => 0]);
        }
    }

    public function down(): void
    {
        // nothing to undo: the rows were closed, not removed, and are not reopened
    }
};
