<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A host moved to another agency in the middle of a window carries his progress (owner 11-13): the salary row of the new agency records what
 * it counted from the other agencies' rows of the window and what those rows had already paid, and the confirm (ProcessTargetDiamonds)
 * records how many of the carried diamonds it consumed, and the carried pay that went with the consumed tier (the next row earns the tier again
 * from new diamonds, as a host who never moved does). Audit columns: the money is always worked out again from the rows themselves,
 * under the lock, never read from these.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'carried_diamonds' => 2,
        'carried_paid_host' => 4,
        'carried_paid_agency' => 4,
        'carried_paid_bd' => 4,
        'consumed_carried_diamonds' => 2,
        'consumed_carried_paid_host' => 4,
        'consumed_carried_paid_agency' => 4,
        'consumed_carried_paid_bd' => 4,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('user_target_earnings')) {
            return;
        }
        foreach (self::COLUMNS as $column => $places) {
            if (! Schema::hasColumn('user_target_earnings', $column)) {
                Schema::table('user_target_earnings', function (Blueprint $table) use ($column, $places) {
                    $table->decimal($column, 20, $places)->default(0);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_target_earnings')) {
            return;
        }
        foreach (array_keys(self::COLUMNS) as $column) {
            if (Schema::hasColumn('user_target_earnings', $column)) {
                Schema::table('user_target_earnings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
