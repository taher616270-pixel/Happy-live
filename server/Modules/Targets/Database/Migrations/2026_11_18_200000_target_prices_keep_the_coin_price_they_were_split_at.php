<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's target pricing (11-11 evening, confirmed 11-18): a level or a unit is split in percentages of its diamonds' dollar value
 * at THE coin price, and that price is kept with what was saved - a later price applies to what is saved later only. A ladder generation
 * and a unit price version each keep the coins-per-$1 they were split at. Null on what was saved before (typed in dollars).
 *
 * down(): the two columns go.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (['target_generations', 'unit_target_policies'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'coin_rate')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->unsignedBigInteger('coin_rate')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['target_generations', 'unit_target_policies'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'coin_rate')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->dropColumn('coin_rate');
                });
            }
        }
    }
};
