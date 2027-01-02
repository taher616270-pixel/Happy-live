<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_families__reports')) {
            return;
        }

        Schema::create('f_families__reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_id')->index();
            $table->unsignedInteger('family_id');
            $table->string('reason', 40);
            $table->text('details')->nullable();
            $table->timestamps();

            $table->foreign('family_id')->references('id')->on('families')->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['reporter_id', 'family_id'], 'uq_family_report_once');
            $table->index('family_id', 'idx_family_report_family');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_families__reports');
    }
};
