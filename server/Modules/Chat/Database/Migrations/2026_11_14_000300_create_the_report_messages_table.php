<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_chat__report_messages')) {
            return;
        }

        Schema::create('f_chat__report_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('chat_report_id');
            $table->unsignedBigInteger('chat_message_id')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('type', 32)->nullable();
            $table->text('body')->nullable();
            $table->string('file', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('chat_report_id', 'idx_report_messages_report');
            $table->foreign('chat_report_id')->references('id')->on('chat_reports')->onDelete('cascade')->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_chat__report_messages');
    }
};
