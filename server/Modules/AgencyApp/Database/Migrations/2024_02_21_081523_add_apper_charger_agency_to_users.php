<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded (audit 2026-11-11, defect 1): on a server where the column already exists - the payment
        // gateways own it since 2026_11_06_100000, and a feature's declared user columns land before its
        // migrations - the bare add refused the whole agencies install with 1060.
        if (Schema::hasColumn('users', 'appear_charger_agency')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('appear_charger_agency')->default(1);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'appear_charger_agency')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('appear_charger_agency');
        });
    }
};
