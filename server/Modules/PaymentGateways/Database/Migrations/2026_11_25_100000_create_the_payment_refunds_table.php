<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The purchases a gateway or the bank took back after their coins were delivered (a refund, a chargeback, a dispute), for every gateway, as the gateway told us.
 * Owner 2026-11-25 (the rule he made for Google Play on 2026-11-21): nothing is taken back automatically; the admin is told and decides. One row per gateway,
 * reference and order (dedupe_key is unique: a gateway sends an event more than once), with what was delivered and the buyer balance when it was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_payment_gateways__refunds')) {
            return;
        }

        Schema::create('f_payment_gateways__refunds', function (Blueprint $table) {
            $table->id();
            $table->char('dedupe_key', 64)->unique();
            $table->string('gateway', 32)->index();
            $table->char('token_hash', 64)->index();
            $table->text('reference');
            $table->string('event', 64)->nullable();
            $table->string('order_id', 191)->nullable()->index();
            $table->unsignedBigInteger('coin_log_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('coins')->default(0);
            $table->decimal('usd', 14, 2)->default(0);
            $table->bigInteger('balance_at_record')->nullable();
            $table->boolean('was_test')->default(false);
            $table->timestamp('voided_at')->nullable();
            $table->unsignedTinyInteger('voided_reason')->nullable();
            $table->unsignedTinyInteger('voided_source')->nullable();
            $table->unsignedTinyInteger('refund_type')->nullable();
            $table->string('received_by', 16);
            $table->timestamp('seen_at')->nullable()->index();
            // a pushed refund is not confirmed until the gateway itself says it (the admin is told then)
            $table->timestamp('confirmed_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_payment_gateways__refunds');
    }
};
