<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_levels__exp_grants')) {
            return;
        }

        Schema::create('f_levels__exp_grants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('user_id');
            $table->string('ladder', 8);
            $table->unsignedBigInteger('points');
            $table->unsignedInteger('level_before');
            $table->unsignedInteger('level_after');
            $table->string('reason', 255);
            $table->string('grant_token', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['admin_id', 'grant_token']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_levels__exp_grants');
    }
};
