<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('current_room_chat')->nullable();
            $table->foreign('current_room_chat')->references('id')->on('chat_rooms')->onDelete('set null')->onUpdate('set null');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
        });
    }
};
