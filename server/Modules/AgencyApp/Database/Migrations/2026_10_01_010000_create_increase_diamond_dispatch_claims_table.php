<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#392: IncreaseDiamondJob::handle() ->
 * incrementMonthlyDiamond() is a plain accumulating UPSERT with no dedup of
 * its own - a retry after the increment already committed (queue redelivery,
 * a worker killed right after commit but before it could ack) double-counts
 * a host's monthly diamonds. --tries=2 on meow-workers-supervisor.conf
 * (#368) made this a live risk on every install running it.
 *
 * Same shape as coin_log_dispatch_claims (#212): a dedicated table, not a
 * column on monthly_diamond_receives, because the increment there is a
 * genuine accumulating UPSERT (ON DUPLICATE KEY UPDATE += ) - there is no
 * single row a "have I already applied THIS gift's diamonds" flag could live
 * on without conflating it with every other gift that ever hit the same
 * (user, agency, month, year) bucket.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('increase_diamond_dispatch_claims')) {
            return;
        }

        Schema::create('increase_diamond_dispatch_claims', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_key', 64);
            $table->timestamps();

            $table->unique('dispatch_key', 'increase_diamond_dispatch_claims_dispatch_key_unique');
            $table->index('created_at', 'increase_diamond_dispatch_claims_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('increase_diamond_dispatch_claims');
    }
};
