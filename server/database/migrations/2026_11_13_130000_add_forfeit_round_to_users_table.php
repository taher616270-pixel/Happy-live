<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.forfeit_round: how many times the balances of this account were settled (AccountForfeiters::run takes the next number under the row's lock).
 * A delete, a restore and a second delete are rounds 1, 2, 3, so a ledger line keyed by the round never meets the line of an earlier delete.
 * Adds the column only when it is missing (safe to run again).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'forfeit_round')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('forfeit_round')->default(0);
            });
        }
    }

    public function down(): void
    {
    }
};
