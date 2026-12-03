<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Friendship is its own relation, made by a request and its acceptance, and independent of following: one row per pair (user_a_id is
 * the smaller id), written only when a request is accepted.
 *
 * Existing data: the accepted friend requests become friendships. Two people who merely follow each other are NOT friends (they never
 * asked and accepted). Then number_of_friends is counted again from the new table; the old values are kept in
 * f_profile__friend_counts_backup first, and down() puts them back and drops both tables. The follows are never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_profile__friendships')) {
            Schema::create('f_profile__friendships', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_a_id');
                $table->unsignedBigInteger('user_b_id');
                $table->timestamps();
                $table->unique(['user_a_id', 'user_b_id'], 'f_profile__friendships_pair_unique');
                $table->index('user_b_id', 'f_profile__friendships_b_idx');
            });
        }

        if (Schema::hasTable('f_profile__friend_requests')) {
            DB::statement('INSERT IGNORE INTO f_profile__friendships (user_a_id, user_b_id, created_at, updated_at)
                SELECT LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id), MIN(updated_at), MIN(updated_at)
                FROM f_profile__friend_requests WHERE status = 1 AND sender_id <> receiver_id
                GROUP BY LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id)');
        }

        if (! Schema::hasTable('f_profile__friend_counts_backup')) {
            Schema::create('f_profile__friend_counts_backup', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->unsignedInteger('number_of_friends')->default(0);
            });
        }
        // the first values are kept: running this again never overwrites what was saved
        DB::statement('INSERT IGNORE INTO f_profile__friend_counts_backup (user_id, number_of_friends) SELECT id, number_of_friends FROM users');

        // the count of the friendships whose other side is a live account (written here, a migration does not call the application's code)
        DB::update('UPDATE users u SET u.number_of_friends =
            (SELECT COUNT(*) FROM f_profile__friendships fa JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lua ON lua.id = fa.user_b_id WHERE fa.user_a_id = u.id)
            + (SELECT COUNT(*) FROM f_profile__friendships fb JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lub ON lub.id = fb.user_a_id WHERE fb.user_b_id = u.id)');
    }

    public function down(): void
    {
        if (Schema::hasTable('f_profile__friend_counts_backup')) {
            DB::update('UPDATE users u JOIN f_profile__friend_counts_backup b ON b.user_id = u.id SET u.number_of_friends = b.number_of_friends');
            Schema::drop('f_profile__friend_counts_backup');
        }
        Schema::dropIfExists('f_profile__friendships');
    }
};
