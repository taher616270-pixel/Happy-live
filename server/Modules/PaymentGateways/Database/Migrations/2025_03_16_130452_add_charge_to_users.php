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
        Schema::table('users', function (Blueprint $table) {
            // sub_charger_level belongs to levels_charge now (its migration adds it): skipped when it is there already
            if (! Schema::hasColumn('users', 'sub_charger_level')) {
                $table->integer('sub_charger_level')->nullable();
            }
            $table->integer('sub_charger_coins')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sub_charger_coins');
        });
    }
};
