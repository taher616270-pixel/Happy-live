<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The panel's "add coins" to a charge agency leaves its own audit on the `charges` row, written by the engine and not by the form: the balance
 * after the move, the address and browser the press came from, and the name of the admin who made it. The row is a ledger: no job prunes it, so
 * it outlives the 90 days of the operation log. Added only when missing; no row is read or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charges')) {
            return;
        }
        Schema::table('charges', function (Blueprint $table) {
            if (! Schema::hasColumn('charges', 'balance_after')) {
                $table->decimal('balance_after', 18, 2)->nullable();
            }
            if (! Schema::hasColumn('charges', 'actor_ip')) {
                $table->string('actor_ip', 45)->nullable();
            }
            if (! Schema::hasColumn('charges', 'actor_agent')) {
                $table->string('actor_agent', 255)->nullable();
            }
            if (! Schema::hasColumn('charges', 'actor_name')) {
                $table->string('actor_name', 191)->nullable();
            }
        });
    }

    public function down(): void
    {
        // nothing: a column that holds the audit of money moves is never dropped by a rollback
    }
};
