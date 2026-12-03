<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('chat_room_members') || ! Schema::hasTable('chat_rooms')) {
            return;
        }

        if (! Schema::hasColumn('chat_room_members', 'hidden_at')) {
            Schema::table('chat_room_members', function (Blueprint $table) {
                $table->timestamp('hidden_at')->nullable();
            });
        }

        if (! Schema::hasColumn('chat_rooms', 'user_1_deleted')) {
            return;
        }

        if (! Schema::hasTable('f_chat__rooms_deleted_backup')) {
            Schema::create('f_chat__rooms_deleted_backup', function (Blueprint $table) {
                $table->unsignedBigInteger('chat_room_id')->primary();
                $table->dateTime('user_1_deleted')->nullable();
                $table->dateTime('user_2_deleted')->nullable();
            });
        }

        DB::table('chat_rooms')
            ->where(fn ($q) => $q->whereNotNull('user_1_deleted')->orWhereNotNull('user_2_deleted'))
            ->orderBy('id')
            ->chunkById(500, function ($rooms) {
                foreach ($rooms as $room) {
                    DB::table('f_chat__rooms_deleted_backup')->updateOrInsert(
                        ['chat_room_id' => $room->id],
                        ['user_1_deleted' => $room->user_1_deleted, 'user_2_deleted' => $room->user_2_deleted]
                    );
                    foreach ([[$room->user_id, $room->user_1_deleted], [$room->user_id2, $room->user_2_deleted]] as [$userId, $deletedAt]) {
                        if (! $userId || ! $deletedAt) {
                            continue;
                        }
                        if (DB::table('chat_room_members')->where('chat_room_id', $room->id)->where('user_id', $userId)->exists()) {
                            DB::table('chat_room_members')->where('chat_room_id', $room->id)->where('user_id', $userId)->whereNull('hidden_at')->update(['hidden_at' => $deletedAt, 'cleared_seq' => (int) $room->last_seq, 'last_read_seq' => (int) $room->last_seq]);
                        } else {
                            DB::table('chat_room_members')->insert([
                                'chat_room_id' => $room->id,
                                'user_id' => $userId,
                                'status' => 'active',
                                'last_read_seq' => (int) $room->last_seq,
                                'cleared_seq' => (int) $room->last_seq,
                                'hidden_at' => $deletedAt,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_rooms') || ! Schema::hasTable('chat_room_members')) {
            return;
        }

        if (! Schema::hasColumn('chat_rooms', 'user_1_deleted')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->dateTime('user_1_deleted')->nullable();
                $table->dateTime('user_2_deleted')->nullable();
            });
        }

        if (Schema::hasColumn('chat_room_members', 'hidden_at')) {
            DB::table('chat_room_members')->whereNotNull('hidden_at')->orderBy('id')->chunkById(500, function ($members) {
                foreach ($members as $member) {
                    $room = DB::table('chat_rooms')->where('id', $member->chat_room_id)->first();
                    if (! $room) {
                        continue;
                    }
                    $column = (int) $room->user_id === (int) $member->user_id ? 'user_1_deleted' : ((int) $room->user_id2 === (int) $member->user_id ? 'user_2_deleted' : null);
                    if ($column) {
                        DB::table('chat_rooms')->where('id', $room->id)->update([$column => $member->hidden_at]);
                    }
                }
            });

            Schema::table('chat_room_members', function (Blueprint $table) {
                $table->dropColumn('hidden_at');
            });
        }

        Schema::dropIfExists('f_chat__rooms_deleted_backup');
    }
};
