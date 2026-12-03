<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * agencies.pending_coins: the gold coins of a charge agency that are held for a withdrawal request that is not decided yet (the withdrawal add-on
 * holds them when the agency asks and takes them for good, or gives them back, on the verdict). What the agency can still ask for is
 * `coins - pending_coins`. Added only when the table has no such column; no row is read or changed, every agency starts with nothing held.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agencies') || Schema::hasColumn('agencies', 'pending_coins')) {
            return;
        }

        Schema::table('agencies', function (Blueprint $table) {
            $table->unsignedBigInteger('pending_coins')->default(0);
        });
    }

    public function down(): void
    {
        // nothing: a column that holds a hold is never dropped by a rollback
    }
};
