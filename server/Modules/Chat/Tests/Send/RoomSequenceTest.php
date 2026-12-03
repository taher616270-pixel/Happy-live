<?php

namespace Modules\Chat\Tests\Send;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Chat\Http\Services\NextServerSeqService;

class RoomSequenceTest extends RoomSequenceTestCase
{


    public function test_next_server_seq_is_sequential_and_gap_free(): void
    {
        $this->migration('2026_06_01_100002_add_sequence_to_chat_rooms_table.php')->up();

        $this->seedUser(1);
        $roomId = DB::table('chat_rooms')->insertGetId([
            'user_id' => 1, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now(),
        ]);

        config(['chat.seq.driver' => 'db']);
        $service = new NextServerSeqService();

        $seqs = [];
        for ($i = 0; $i < 50; $i++) {
            $seqs[] = $service->next($roomId);
        }

        $this->assertSame(range(1, 50), $seqs, 'server_seq must be contiguous 1..50');
        $this->assertSame(count($seqs), count(array_unique($seqs)), 'no duplicate seq values');

        $this->assertSame(50, (int) DB::table('chat_rooms')->where('id', $roomId)->value('last_seq'));
    }

    public function test_reserve_allocates_contiguous_block(): void
    {
        $this->migration('2026_06_01_100002_add_sequence_to_chat_rooms_table.php')->up();

        $this->seedUser(1);
        $roomId = DB::table('chat_rooms')->insertGetId([
            'user_id' => 1, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now(),
        ]);

        config(['chat.seq.driver' => 'db']);
        $service = new NextServerSeqService();

        $first = $service->next($roomId);
        $block = $service->reserve($roomId, 10);
        $after = $service->next($roomId);

        $this->assertSame(1, $first);
        $this->assertSame(['from' => 2, 'to' => 11], $block);
        $this->assertSame(12, $after);
        $this->assertSame(10, $block['to'] - $block['from'] + 1);
    }

    public function test_seq_is_isolated_per_room(): void
    {
        $this->migration('2026_06_01_100002_add_sequence_to_chat_rooms_table.php')->up();

        $this->seedUser(1);
        $roomA = DB::table('chat_rooms')->insertGetId(['user_id' => 1, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);
        $roomB = DB::table('chat_rooms')->insertGetId(['user_id' => 1, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);

        config(['chat.seq.driver' => 'db']);
        $service = new NextServerSeqService();

        $this->assertSame(1, $service->next($roomA));
        $this->assertSame(2, $service->next($roomA));
        $this->assertSame(1, $service->next($roomB));
        $this->assertSame(3, $service->next($roomA));
        $this->assertSame(2, $service->next($roomB));
    }


    public function test_chat_room_members_unique_prevents_duplicate_membership(): void
    {
        $this->migration('2026_06_01_100002_add_sequence_to_chat_rooms_table.php')->up();
        $this->migration('2026_06_01_100003_create_chat_room_members_table.php')->up();

        $this->seedUser(1);
        $roomId = DB::table('chat_rooms')->insertGetId([
            'user_id' => 1, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('chat_room_members')->insert([
            'chat_room_id' => $roomId, 'user_id' => 1, 'role' => 'member', 'status' => 'active',
            'last_read_seq' => 0, 'last_delivered_seq' => 0, 'cleared_seq' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('chat_room_members')->insert([
            'chat_room_id' => $roomId, 'user_id' => 1, 'role' => 'admin', 'status' => 'active',
            'last_read_seq' => 0, 'last_delivered_seq' => 0, 'cleared_seq' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }


    public function test_backfill_produces_membership_and_sequential_seq(): void
    {
        $this->migrateUpAll();

        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);

        $room1 = DB::table('chat_rooms')->insertGetId([
            'user_id' => 1, 'user_id2' => 2, 'type' => 'friends',
            'created_at' => '2025-01-01 10:00:00', 'updated_at' => now(),
        ]);
        $room2 = DB::table('chat_rooms')->insertGetId([
            'user_id' => 3, 'user_id2' => null, 'type' => 'friends',
            'created_at' => '2025-01-02 10:00:00', 'updated_at' => now(),
        ]);

        $m1 = DB::table('chat_messages')->insertGetId(['chat_room_id' => $room1, 'user_id' => 1, 'message' => 'a', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now()]);
        $m2 = DB::table('chat_messages')->insertGetId(['chat_room_id' => $room1, 'user_id' => 2, 'message' => 'b', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now()]);
        $m3 = DB::table('chat_messages')->insertGetId(['chat_room_id' => $room1, 'user_id' => 1, 'message' => 'c', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now()]);
        $m4 = DB::table('chat_messages')->insertGetId(['chat_room_id' => $room2, 'user_id' => 3, 'message' => 'd', 'status' => 'sended', 'created_at' => now(), 'updated_at' => now()]);

        $exit = Artisan::call('chat:backfill-sequence-members', ['--message-chunk' => 2]);
        $this->assertSame(0, $exit);

        $this->assertSame(1, (int) DB::table('chat_messages')->where('id', $m1)->value('server_seq'));
        $this->assertSame(2, (int) DB::table('chat_messages')->where('id', $m2)->value('server_seq'));
        $this->assertSame(3, (int) DB::table('chat_messages')->where('id', $m3)->value('server_seq'));
        $this->assertSame(1, (int) DB::table('chat_messages')->where('id', $m4)->value('server_seq'));

        $this->assertSame(3, (int) DB::table('chat_rooms')->where('id', $room1)->value('last_seq'));
        $this->assertSame(1, (int) DB::table('chat_rooms')->where('id', $room2)->value('last_seq'));

        $room1Members = DB::table('chat_room_members')->where('chat_room_id', $room1)->pluck('user_id')->sort()->values()->all();
        $this->assertSame([1, 2], $room1Members);

        $room2Members = DB::table('chat_room_members')->where('chat_room_id', $room2)->pluck('user_id')->all();
        $this->assertSame([3], $room2Members);

        $sample = DB::table('chat_room_members')->where('chat_room_id', $room1)->where('user_id', 1)->first();
        $this->assertSame('member', $sample->role);
        $this->assertSame('active', $sample->status);
        $this->assertStringStartsWith('2025-01-01', (string) $sample->joined_at);
    }


    private function indexExists(string $table, string $index): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.statistics')
            ->where('table_schema', $database)
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }

    private function columnDataType(string $table, string $column): string
    {
        $database = DB::getDatabaseName();

        return (string) DB::table('information_schema.columns')
            ->where('table_schema', $database)
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->value('data_type');
    }
}
