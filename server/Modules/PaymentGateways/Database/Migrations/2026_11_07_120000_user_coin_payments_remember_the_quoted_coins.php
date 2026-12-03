<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An OPay or CashFree order remembers the coins and the dollar price the package had when the order was made, and the delivery pays out
 * those: a package the admin edits between the order and the payment changes the next order, not this one. Both columns are empty on an
 * order opened before this: such an order is delivered from the package as it reads at the payment, as it always was.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('user_coin_payments')) {
            return;
        }

        Schema::table('user_coin_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('user_coin_payments', 'obtained_coins')) {
                $table->unsignedBigInteger('obtained_coins')->nullable();
            }
            if (! Schema::hasColumn('user_coin_payments', 'paid_usd')) {
                $table->decimal('paid_usd', 20, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_coin_payments')) {
            return;
        }

        Schema::table('user_coin_payments', function (Blueprint $table) {
            foreach (['paid_usd', 'obtained_coins'] as $column) {
                if (Schema::hasColumn('user_coin_payments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
