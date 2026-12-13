<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 11-16: the excess diamonds of a period are valued at the user-diamond price of the wallet (wallet.diamond_quote) - as the host's coins,
 * or as the app's profit. Each guard row of remaining_diamonds keeps the price it was valued at: rate_n (the coin price N, coins per dollar) and
 * convert_bp (the conversion, basis points). Additive and nullable: the rows written before keep NULL (they were priced by the old percentage).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remaining_diamonds')) {
            return;
        }

        Schema::table('remaining_diamonds', function (Blueprint $table) {
            if (! Schema::hasColumn('remaining_diamonds', 'rate_n')) {
                $table->unsignedBigInteger('rate_n')->nullable()->after('remaining');
            }
            if (! Schema::hasColumn('remaining_diamonds', 'convert_bp')) {
                $table->unsignedInteger('convert_bp')->nullable()->after('rate_n');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('remaining_diamonds')) {
            return;
        }

        Schema::table('remaining_diamonds', function (Blueprint $table) {
            foreach (['convert_bp', 'rate_n'] as $column) {
                if (Schema::hasColumn('remaining_diamonds', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
