<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The broadcast's own table: a live stream is no longer a row of `rooms` with type 'live'.
 *
 * The columns are the ones the broadcast used on `rooms`, with the same meaning and the same id (the engine keys a broadcast by it):
 * owner_id (rooms.uid), numid, title (room_name), cover (room_cover), intro, status (room_status: 1 open .. 4), is_live, is_broadcasting
 * (the host is publishing video), live_viewers_total (the running broadcast's unique viewers), the ordering flags the lives list sorts by
 * (pin, is_top, hot, hour_hot), is_comment_closed and the dates.
 *
 * id is NOT copied from a sequence of this table: `live:copy-streams` brings the old rows with their old ids, and sets the next id well above
 * the rooms' so a new stream never takes an id a room has (the engine would see two broadcasts under one name).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_live__streams')) {
            return;
        }

        Schema::create('f_live__streams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id');
            $table->string('numid', 50)->nullable();
            $table->string('title', 500)->default('');
            $table->string('cover', 255)->nullable();
            $table->string('intro', 500)->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->boolean('is_live')->default(false);
            $table->boolean('is_broadcasting')->default(false);
            $table->unsignedInteger('live_viewers_total')->default(0);
            $table->boolean('pin')->default(false);
            $table->unsignedTinyInteger('is_top')->default(2);
            $table->unsignedInteger('hot')->default(0);
            $table->unsignedBigInteger('hour_hot')->default(0);
            $table->boolean('is_comment_closed')->default(false);
            $table->timestamps();

            $table->index('owner_id', 'live_streams_owner_id_index');
            $table->index(['status', 'is_live', 'is_broadcasting'], 'live_streams_on_air_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_live__streams');
    }
};
