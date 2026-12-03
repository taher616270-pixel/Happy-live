<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The broadcast's own guest seats: who sits where on a stream. Same columns and meaning as the room microphones (position; user_id NULL = empty;
 * status as the app writes it), keyed by the stream. Nothing in it is shared with the voice rooms.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_live__stream_seats')) {
            return;
        }

        Schema::create('f_live__stream_seats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stream_id');
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status', 20)->default('0');
            $table->timestamps();

            $table->unique(['stream_id', 'position'], 'live_stream_seats_unique');
            $table->index('user_id', 'live_stream_seats_user_id_index');

            $table->foreign('stream_id', 'fk_live_stream_seats_stream')->references('id')->on('f_live__streams')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_live__stream_seats');
    }
};
