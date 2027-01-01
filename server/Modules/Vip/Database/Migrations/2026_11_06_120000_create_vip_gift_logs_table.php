<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The VIP gift history (the center's "Gift history"): one row per VIP given from one user to another, written in the same transaction as
     * the gift. A users_vips row only remembers its LAST sender (a gift sent on is overwritten), so the history of who gave what could not be
     * read from it. A new table: nothing on a live table changes. The gifts already made (a row still holding its sender) are copied once.
     * The date of a copied BUY is exact (the row is made by the purchase); the date of a copied SEND is APPROXIMATE: nothing recorded the moment of
     * the send, so the last touch of the row (updated_at) stands for it and can be later than the gift (a wear after it moves it).
     */
    public function up(): void
    {
        if (! Schema::hasTable('vip_gift_logs')) {
            Schema::create('vip_gift_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sender_id');
                $table->unsignedBigInteger('recipient_id');
                $table->unsignedBigInteger('user_vip_id')->nullable();
                $table->unsignedBigInteger('vip_id')->nullable();
                $table->unsignedInteger('level')->nullable();
                $table->unsignedInteger('days')->default(0);
                $table->unsignedInteger('qty')->default(1);
                $table->string('kind', 16)->default('send');
                $table->timestamp('created_at')->nullable();
                $table->index(['sender_id', 'id']);
                $table->index(['recipient_id', 'id']);
            });
        }

        // the copy runs when the table is EMPTY (a run that made the table and stopped before the copy is finished by the next run; a table with
        // history is never copied twice)
        if (DB::table('vip_gift_logs')->doesntExist() && Schema::hasTable('users_vips') && Schema::hasColumn('users_vips', 'receive_type') && Schema::hasColumn('users_vips', 'sender_id')) {
            DB::statement(
                "INSERT INTO vip_gift_logs (sender_id, recipient_id, user_vip_id, vip_id, level, days, qty, kind, created_at)
                 SELECT sender_id, user_id, id, vip_id, level, COALESCE(days, 0), COALESCE(qty, 1), IF(receive_type = 'send-vip', 'send', 'buy'), IF(receive_type = 'send-vip', COALESCE(updated_at, created_at), COALESCE(created_at, updated_at))
                 FROM users_vips WHERE sender_id > 0 AND sender_id <> user_id AND receive_type IN ('send-vip', 'buy-vip') AND deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vip_gift_logs');
    }
};
