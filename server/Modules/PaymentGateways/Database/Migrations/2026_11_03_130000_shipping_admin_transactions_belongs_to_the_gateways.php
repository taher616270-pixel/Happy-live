<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The coin ledger of the country -> agency chain (it began as the shipping super admin's ledger) is written only by this feature (ShippingAgencyCoinsEngine), so the table is declared
 * here. It used to be created by the agencies' 2026_08_10_120000 migration. A server that already has the table (made there, then
 * renamed operation_uuid -> operation_key by the uid rename) is untouched; a server without the agencies gets the same table in its
 * current shape. admin_users.di, the other thing that migration added, stays with the agencies.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipping_admin_transactions')) {
            return;
        }

        Schema::create('shipping_admin_transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('operation_key', 64);
            // shipping_fund_out | shipping_fund_in | shipping_charge_out | shipping_charge_in
            $table->string('type', 40);
            // fund | charge
            $table->string('operation', 20);

            // actor whose balance was debited
            $table->string('sender_type', 40);
            $table->unsignedBigInteger('sender_id');

            // party whose balance was credited
            $table->string('receiver_type', 40);
            $table->unsignedBigInteger('receiver_id');

            $table->bigInteger('coins');
            $table->bigInteger('before_amount')->default(0);
            $table->bigInteger('after_amount')->default(0);

            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();

            $table->timestamps();

            $table->unique(['operation_key', 'type'], 'shipping_admin_tx_key_type_unique');
            $table->index('sender_id');
            $table->index('receiver_id');
        });
    }

    public function down(): void
    {
        // the ledger is money history: it is never dropped by a rollback
    }
};
