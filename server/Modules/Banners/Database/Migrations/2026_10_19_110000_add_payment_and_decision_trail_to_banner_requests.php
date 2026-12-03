<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a banner placement request has to remember so that whoever paid for it can be paid back exactly once and to the right wallet:
 *
 *   paid_round       1 for the first payment, +1 each time a rejected request is sent again and paid for again. A refund is owed per
 *                    (request, round): the key the payer keeps.
 *   payer_type/_id   whose wallet paid (country 12), written when it paid. The refund goes there, not to wherever the requester
 *                    account points on the day the refund runs.
 *   decided_at       when the last decision was taken (Y-m-d H:i:s.u), and decided_by_id who took it - a rejection whose announcement
 *                    never ran (the process died after the commit) can be found and announced again.
 *
 * Rows that already exist keep NULL in the last four and round 1: they were refunded in the old way, inside the rejection.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('superadmin_banner_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('superadmin_banner_requests', 'paid_round')) {
                $table->unsignedInteger('paid_round')->default(1);
            }
            if (! Schema::hasColumn('superadmin_banner_requests', 'payer_type')) {
                $table->string('payer_type', 16)->nullable();
            }
            if (! Schema::hasColumn('superadmin_banner_requests', 'payer_id')) {
                $table->unsignedBigInteger('payer_id')->nullable();
            }
            if (! Schema::hasColumn('superadmin_banner_requests', 'decided_at')) {
                $table->string('decided_at', 32)->nullable();
            }
            if (! Schema::hasColumn('superadmin_banner_requests', 'decided_by_id')) {
                $table->unsignedBigInteger('decided_by_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        // the columns are the proof of who paid and was paid back: never dropped by a rollback
    }
};
