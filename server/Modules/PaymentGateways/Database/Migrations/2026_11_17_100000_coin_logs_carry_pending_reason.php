<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A paid order whose coins could not be added (the balance would pass the largest one) stays pending, and the row says why:
 * the money was taken, so the order is kept to be delivered later instead of vanishing. Cleared when the order is delivered.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coin_logs') && ! Schema::hasColumn('coin_logs', 'pending_reason')) {
            Schema::table('coin_logs', function (Blueprint $table) {
                $table->string('pending_reason', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('coin_logs', 'pending_reason')) {
            Schema::table('coin_logs', function (Blueprint $table) {
                $table->dropColumn('pending_reason');
            });
        }
    }
};
