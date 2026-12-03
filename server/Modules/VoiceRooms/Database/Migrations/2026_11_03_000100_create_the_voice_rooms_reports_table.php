<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The reports a person files in a room about another person (the room's own, not the shared users' one). Safe to run again. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('f_voice_rooms__reports')) {
            return;
        }

        Schema::create('f_voice_rooms__reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_id');
            $table->unsignedBigInteger('reported_user_id');
            $table->unsignedBigInteger('room_id');
            $table->string('type', 32);
            $table->text('details');
            $table->string('image', 255)->nullable();
            $table->timestamps();

            $table->index(['reporter_id', 'created_at']);
            $table->index('reported_user_id');
            $table->index('room_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_voice_rooms__reports');
    }
};
