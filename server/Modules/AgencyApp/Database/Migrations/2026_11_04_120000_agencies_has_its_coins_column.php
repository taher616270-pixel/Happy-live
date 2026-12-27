<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `agencies.coins` (the agency's coin balance) used to be added by payment_gateways (add_coins_to_agencies), and that migration now does
 * nothing on a server where the agencies table is not there yet. Installed in that order (the gateways first, agencies after), the table
 * is created without it, and the conversion 2026_08_10_130000 returns silently. The feature makes sure the column exists, in the type
 * every server ends up with (BIGINT UNSIGNED NOT NULL DEFAULT 0). A server that has it keeps it as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agencies') || Schema::hasColumn('agencies', 'coins')) {
            return;
        }

        Schema::table('agencies', function (Blueprint $table) {
            $table->unsignedBigInteger('coins')->default(0);
        });
    }

    public function down(): void
    {
        // nothing: a column that holds balances is never dropped by a rollback
    }
};
