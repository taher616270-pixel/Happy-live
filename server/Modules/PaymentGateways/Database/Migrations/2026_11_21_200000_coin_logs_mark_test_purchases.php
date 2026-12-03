<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A store purchase that took no money (a Google Play license test, delivered only while the admin allows test purchases) is marked on its order row:
 * paid_usd 0 alone cannot tell it from a free package, and a report of the gateways' orders must be able to leave it out.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coin_logs') && ! Schema::hasColumn('coin_logs', 'is_test')) {
            Schema::table('coin_logs', function (Blueprint $table) {
                $table->boolean('is_test')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('coin_logs', 'is_test')) {
            Schema::table('coin_logs', function (Blueprint $table) {
                $table->dropColumn('is_test');
            });
        }
    }
};
