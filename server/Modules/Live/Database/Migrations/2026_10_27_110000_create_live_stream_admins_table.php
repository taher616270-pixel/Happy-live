<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The broadcast's own admins: the people the host lets moderate his stream. Same columns and meaning as the old per-room admins
 * (permissions NULL = every power, a list = only those keys), keyed by the stream.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_live__stream_admins')) {
            return;
        }

        Schema::create('f_live__stream_admins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stream_id');
            $table->unsignedBigInteger('user_id');
            $table->json('permissions')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamps();

            $table->unique(['stream_id', 'user_id'], 'live_stream_admins_unique');
            $table->index('user_id', 'live_stream_admins_user_id_index');

            $table->foreign('stream_id', 'fk_live_stream_admins_stream')->references('id')->on('f_live__streams')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_live__stream_admins');
    }
};
