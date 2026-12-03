<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The permanent trail of every press of "Deliver" on a held order: which coin_logs row, which staff member, how many coins, what came of it
 * (ok / already_released / failed) and when. No foreign key on purpose: the trail outlives the order and the staff row. down() drops the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_payment_gateways__held_order_log')) {
            return;
        }

        Schema::create('f_payment_gateways__held_order_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('coin_log_id');
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->bigInteger('coins')->default(0);
            $table->string('result', 20);
            $table->string('reason', 40)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['coin_log_id', 'created_at'], 'idx_f_pg_held_log_coin_log');
            $table->index('admin_id', 'idx_f_pg_held_log_admin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_payment_gateways__held_order_log');
    }
};
