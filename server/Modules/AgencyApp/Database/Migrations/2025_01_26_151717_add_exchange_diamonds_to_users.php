<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // guarded (11-14): a server whose users already carry the column from the old single app, with no line of this migration
        // in `migrations` (appgo-test, Meow Live, the clients), refused the whole agencies install with 1060 Duplicate column
        if (Schema::hasColumn('users', 'exchange_diamonds')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $column = $table->double('exchange_diamonds')->default(0);
            // (a base installed alone has no such column: it is dropped there, and the position is cosmetic)
            if (Schema::hasColumn('users', 'monthly_diamond_received')) {
                $column->after('monthly_diamond_received');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('exchange_diamonds');
        });
    }
};
