<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who the engine keeps out of which broadcast, and who asked for it (the host, the panel's "watching live streams", an account ban): a short kick
 * never shortens a longer ban, and lifting the panel's ban never lifts the host's.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_live__stream_bans')) {
            return;
        }

        Schema::create('f_live__stream_bans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stream_id');
            $table->unsignedBigInteger('user_id');
            $table->string('source', 10);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['stream_id', 'user_id', 'source'], 'live_stream_bans_unique');
            $table->index('user_id', 'live_stream_bans_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_live__stream_bans');
    }
};
