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
        Schema::table('gift_logs', function (Blueprint $table) {
            // $table->unsignedInteger('moent_id')->nullable();
            // The column is always added (the gift code writes it). Its foreign key needs the Moment feature's table, so on a
            // server without that feature the key is left out; Modules/Moment adds it when the feature is installed.
            $column = $table->foreignId('moent_id')->nullable();
            if (Schema::hasTable('moment')) {
                $column->constrained('moment')->onDelete('cascade');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gift_logs', function (Blueprint $table) {
            $table->dropColumn('moent_id');

        });
    }
};
