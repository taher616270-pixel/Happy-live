<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Friend requests: one row per ordered pair (sender asked receiver). status 0 pending, 1 accepted, 2 declined, 3 cancelled.
 * Asking again after a decline or a cancel reuses the row (back to pending), so a pair never has two rows.
 * A new table only: nothing existing is touched; down() drops this table and no other.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_profile__friend_requests')) {
            return;
        }

        Schema::create('f_profile__friend_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sender_id');
            $table->unsignedBigInteger('receiver_id');
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['sender_id', 'receiver_id'], 'f_profile__friend_requests_pair_unique');
            $table->index(['receiver_id', 'status', 'seen_at'], 'f_profile__friend_requests_inbox_idx');
            $table->index(['sender_id', 'status'], 'f_profile__friend_requests_outbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f_profile__friend_requests');
    }
};
