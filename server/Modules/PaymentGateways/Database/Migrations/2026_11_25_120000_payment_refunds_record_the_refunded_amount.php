<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only. The refund row also records what the gateway really gave back, in USD, when it says (a partial refund is not a full one); null when it does not
 * say or it is not in USD. Safe to run any number of times: nothing is read, changed or dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_payment_gateways__refunds') || Schema::hasColumn('f_payment_gateways__refunds', 'refunded_usd')) {
            return;
        }

        Schema::table('f_payment_gateways__refunds', function (Blueprint $table) {
            $table->decimal('refunded_usd', 14, 2)->nullable()->after('usd');
        });
    }

    public function down(): void
    {
        // the column stays: the rows it holds are what the admin acts on
    }
};
