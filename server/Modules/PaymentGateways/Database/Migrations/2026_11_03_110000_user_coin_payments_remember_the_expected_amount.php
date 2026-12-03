<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An OPay or CashFree order remembers the money it asked the buyer for (the amount in the gateway's currency and the currency), so a
 * confirmation that reports another amount or currency delivers nothing. Both columns are empty on an order opened before this: such
 * an order is compared with the package price at the current rate.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('user_coin_payments')) {
            return;
        }

        Schema::table('user_coin_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('user_coin_payments', 'expected_amount')) {
                $table->decimal('expected_amount', 20, 2)->nullable()->after('order_no');
            }
            if (! Schema::hasColumn('user_coin_payments', 'expected_currency')) {
                $table->string('expected_currency', 8)->nullable()->after('expected_amount');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_coin_payments')) {
            return;
        }

        Schema::table('user_coin_payments', function (Blueprint $table) {
            foreach (['expected_currency', 'expected_amount'] as $column) {
                if (Schema::hasColumn('user_coin_payments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
