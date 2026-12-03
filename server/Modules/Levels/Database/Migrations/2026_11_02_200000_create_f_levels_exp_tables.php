<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_levels__exp_awards')) {
            Schema::create('f_levels__exp_awards', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('ladder', 8);
                $table->string('source', 64);
                $table->string('award_key', 120);
                $table->unsignedBigInteger('amount');
                $table->unsignedBigInteger('applied');
                $table->date('awarded_on');
                $table->timestamp('created_at')->nullable();
                $table->unique(['source', 'award_key', 'user_id']);
                $table->index(['user_id', 'source', 'awarded_on']);
            });
        }

        if (! Schema::hasTable('f_levels__exp_source_settings')) {
            Schema::create('f_levels__exp_source_settings', function (Blueprint $table) {
                $table->string('source', 64)->primary();
                $table->boolean('enabled')->default(true);
                $table->decimal('multiplier', 10, 2)->nullable();
                $table->unsignedBigInteger('fixed_amount')->nullable();
                $table->unsignedBigInteger('daily_cap_per_user')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('f_levels__exp_source_settings');
        Schema::dropIfExists('f_levels__exp_awards');
    }
};
