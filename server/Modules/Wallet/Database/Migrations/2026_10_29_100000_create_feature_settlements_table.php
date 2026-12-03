<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The record `feature:settle-and-freeze` writes. The table came with the base's schema dump on every server that
 * already runs the app; a fresh install gets it here, with the wallet that writes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('feature_settlements')) {
            return;
        }
        Schema::create('feature_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->json('accounts');
            $table->string('applied_by', 120)->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_settlements');
    }
};
