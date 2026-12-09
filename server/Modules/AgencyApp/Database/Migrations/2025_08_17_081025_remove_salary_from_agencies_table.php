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
        // the column exists only where the base migration 2023_06_03_211311 added it (or the replay after it): a feature installed
        // alone never had it
        if (Schema::hasTable('agencies') && Schema::hasColumn('agencies', 'salary')) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->dropColumn('salary');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->decimal('salary', 10, 2)->nullable(); // adjust type & default if needed

        });
    }
};
