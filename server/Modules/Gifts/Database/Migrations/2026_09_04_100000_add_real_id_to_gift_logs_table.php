<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a reel gift was sent, on the money row itself.
 *
 * Without it a gift on a reel lands in gift_logs with room_id NULL and
 * moent_id NULL - a money row that points at nothing. gift_logs already
 * carries moent_id for exactly this reason.
 *
 * Deliberately NOT a foreign key, unlike moent_id: that one is
 * onDelete('cascade'), so deleting a moment deletes the money rows for the
 * gifts sent on it. A reel being removed must never erase what people paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('gift_logs', 'real_id')) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('real_id')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('gift_logs', 'real_id')) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->dropColumn('real_id');
        });
    }
};
