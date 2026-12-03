<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_reports', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('reporter_id');
            $table->foreign('reporter_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');

            $table->enum('target_type', ['message', 'group', 'user']);
            $table->unsignedBigInteger('target_id');

            $table->unsignedBigInteger('reported_user_id');
            $table->foreign('reported_user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');

            $table->enum('reason', ['abuse', 'harassment', 'fraud', 'inappropriate_content', 'spam', 'other']);
            $table->text('details')->nullable();

            $table->timestamps();

            $table->unique(['reporter_id', 'target_type', 'target_id'], 'uq_chat_report_once');
            $table->index(['target_type', 'target_id'], 'idx_target');
            $table->index('reported_user_id', 'idx_reported_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reports');
    }
};
