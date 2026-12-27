<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * remaining_diamonds learns which target WINDOW a conversion belonged to.
 *
 * Until now the only guard against converting the same remainder twice was
 * "one row per user per calendar month" (RemainingDiamondUsersCommand::
 * alreadyConverted), which is wrong for a daily, weekly or fifteen-day target:
 * a host with two windows in a month had his second window's remainder dropped
 * (measured on a fifteen-day client, 2026-10-11: 1,826,468 diamonds owed, 1,541,461 converted).
 *
 * Additive and nullable. Every existing row keeps NULL in both columns and keeps
 * being read by the monthly path exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remaining_diamonds')) {
            return;
        }

        Schema::table('remaining_diamonds', function (Blueprint $table) {
            if (! Schema::hasColumn('remaining_diamonds', 'period_type')) {
                $table->string('period_type', 20)->nullable()->after('year');
            }
            if (! Schema::hasColumn('remaining_diamonds', 'period_start')) {
                $table->date('period_start')->nullable()->after('period_type');
            }
        });

        // NULL period_start rows (every legacy row, and the monthly path) are exempt:
        // MySQL treats NULLs as distinct in a unique index.
        Schema::table('remaining_diamonds', function (Blueprint $table) {
            $table->unique(['user_id', 'period_type', 'period_start', 'type'], 'uq_remaining_diamonds_window');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('remaining_diamonds')) {
            return;
        }

        Schema::table('remaining_diamonds', function (Blueprint $table) {
            $table->dropUnique('uq_remaining_diamonds_window');
        });

        Schema::table('remaining_diamonds', function (Blueprint $table) {
            foreach (['period_start', 'period_type'] as $column) {
                if (Schema::hasColumn('remaining_diamonds', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
