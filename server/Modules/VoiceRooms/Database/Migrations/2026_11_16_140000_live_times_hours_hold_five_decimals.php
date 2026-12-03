<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * live_times.hours kept two decimals (decimal(10,2)): a short session rounded UP to a hundredth of an hour (36 seconds) and twenty 18-second
 * sessions were credited as 12 minutes. The mic hours are now written to five decimals, cut down. Widening the scale loses nothing: every value
 * that is stored keeps its exact amount.
 *
 * down() leaves the wide column as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('live_times') && Schema::hasColumn('live_times', 'hours')) {
            Schema::table('live_times', function (Blueprint $table) {
                $table->decimal('hours', 12, 5)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // a column is not narrowed back: it would round the hours the rule exists to keep exact
    }
};
