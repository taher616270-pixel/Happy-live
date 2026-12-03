<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROOM_CHUNK = 200;
    private const MESSAGE_CHUNK = 1000;

    public function up(): void
    {
        $this->sequenceMessages();
        $this->addMembers();
    }

    public function down(): void
    {
    }

    private function sequenceMessages(): void
    {
        if (!Schema::hasColumn('chat_messages', 'server_seq') || !Schema::hasColumn('chat_rooms', 'last_seq')) {
            return;
        }

        DB::table('chat_rooms')
            ->select('id')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('chat_messages')
                    ->whereColumn('chat_messages.chat_room_id', 'chat_rooms.id')
                    ->whereNull('chat_messages.server_seq');
            })
            ->orderBy('id')
            ->chunkById(self::ROOM_CHUNK, function ($rooms) {
                foreach ($rooms as $room) {
                    $this->sequenceRoom((int) $room->id);
                }
            });
    }

    private function sequenceRoom(int $roomId): void
    {
        $seq = (int) DB::table('chat_messages')
            ->where('chat_room_id', $roomId)
            ->max('server_seq');

        do {
            $ids = DB::table('chat_messages')
                ->where('chat_room_id', $roomId)
                ->whereNull('server_seq')
                ->orderBy('id')
                ->limit(self::MESSAGE_CHUNK)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            DB::transaction(function () use ($ids, &$seq) {
                foreach ($ids as $id) {
                    $seq++;
                    DB::table('chat_messages')
                        ->where('id', $id)
                        ->whereNull('server_seq')
                        ->update(['server_seq' => $seq]);
                }
            });
        } while ($ids->count() === self::MESSAGE_CHUNK);

        DB::update(
            'UPDATE chat_rooms SET last_seq = GREATEST(last_seq, ?), updated_at = updated_at WHERE id = ?',
            [$seq, $roomId]
        );
    }

    private function addMembers(): void
    {
        if (!Schema::hasTable('chat_room_members')) {
            return;
        }

        $now = now();

        DB::table('chat_rooms')
            ->select(['id', 'user_id', 'user_id2', 'created_at'])
            ->where(function ($q) {
                $q->whereNotNull('user_id')->orWhereNotNull('user_id2');
            })
            ->orderBy('id')
            ->chunkById(self::ROOM_CHUNK, function ($rooms) use ($now) {
                $rows = [];

                foreach ($rooms as $room) {
                    $joinedAt = $room->created_at ?: $now;

                    foreach ([$room->user_id, $room->user_id2] as $participant) {
                        if ($participant === null) {
                            continue;
                        }

                        $rows[] = [
                            'chat_room_id'  => $room->id,
                            'user_id'       => $participant,
                            'role'          => 'member',
                            'status'        => 'active',
                            'last_read_seq' => 0,
                            'joined_at'     => $joinedAt,
                            'created_at'    => $now,
                            'updated_at'    => $now,
                        ];
                    }
                }

                if (!empty($rows)) {
                    DB::table('chat_room_members')->insertOrIgnore($rows);
                }
            });
    }
};
