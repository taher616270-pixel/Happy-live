<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_rooms')) {
            Schema::dropIfExists('f_chat__rooms_deleted_backup');

            return;
        }

        $hasOne = Schema::hasColumn('chat_rooms', 'user_1_deleted');
        $hasTwo = Schema::hasColumn('chat_rooms', 'user_2_deleted');

        if ($hasOne || $hasTwo) {
            $this->assertEveryValueIsOnItsMember($hasOne, $hasTwo);

            Schema::table('chat_rooms', function (Blueprint $table) use ($hasOne, $hasTwo) {
                $drop = array_values(array_filter([$hasOne ? 'user_1_deleted' : null, $hasTwo ? 'user_2_deleted' : null]));
                $table->dropColumn($drop);
            });
        }

        Schema::dropIfExists('f_chat__rooms_deleted_backup');
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_rooms')) {
            return;
        }

        if (! Schema::hasColumn('chat_rooms', 'user_1_deleted')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->dateTime('user_1_deleted')->nullable();
            });
        }
        if (! Schema::hasColumn('chat_rooms', 'user_2_deleted')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->dateTime('user_2_deleted')->nullable();
            });
        }

        if (! Schema::hasTable('chat_room_members') || ! Schema::hasColumn('chat_room_members', 'hidden_at')) {
            return;
        }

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
    }

    private function assertEveryValueIsOnItsMember(bool $hasOne, bool $hasTwo): void
    {
        $hasBackup = Schema::hasTable('f_chat__rooms_deleted_backup');

        $missing = DB::table('chat_rooms as r')
            ->where(function ($q) use ($hasOne, $hasTwo, $hasBackup) {
                foreach ([[$hasOne, 'user_1_deleted'], [$hasTwo, 'user_2_deleted']] as [$exists, $column]) {
                    if (! $exists) {
                        continue;
                    }
                    $q->orWhere(function ($w) use ($column, $hasBackup) {
                        $w->whereNotNull("r.{$column}");
                        if ($hasBackup) {
                            $w->whereNotExists(function ($b) use ($column) {
                                $b->select(DB::raw(1))->from('f_chat__rooms_deleted_backup as b')
                                    ->whereColumn('b.chat_room_id', 'r.id')
                                    ->whereColumn("b.{$column}", "r.{$column}");
                            });
                        }
                    });
                }
            })
            ->orderBy('r.id')
            ->limit(20)
            ->pluck('r.id');

        if ($missing->isNotEmpty()) {
            throw new RuntimeException('chat_rooms.user_1_deleted / user_2_deleted are not dropped: ' . $missing->count() . ' room(s) (ids ' . $missing->implode(', ') . ($missing->count() === 20 ? ', and maybe more' : '') . ') have a deleted-for-me value that 2026_11_12_000100_move_deleted_for_me_to_chat_room_members never copied (no equal row in f_chat__rooms_deleted_backup). Nothing was changed. To go on: for each of these rooms put the value in chat_room_members.hidden_at of the right person (user_1_deleted is chat_rooms.user_id, user_2_deleted is chat_rooms.user_id2) and insert the room into f_chat__rooms_deleted_backup (chat_room_id, user_1_deleted, user_2_deleted) with the values of chat_rooms, then run `php artisan migrate` again.');
        }
    }
};
