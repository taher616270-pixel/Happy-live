<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Http\Services\ChatRoomService;

/**
 * "Deleted for me" of a conversation lives on the member row (hidden_at) and the content is cut with cleared_seq; the room
 * columns user_1_deleted / user_2_deleted are no longer read: a migration copies their values to the members, and a second one drops the columns and the backup
 * table, but only when every value is on its member.
 */
class DeletedForMeTest extends SyncTestCase
{
    private function controller(): \Modules\Chat\Http\Controllers\SyncController
    {
        return new \Modules\Chat\Http\Controllers\SyncController();
    }

    private function move(): object
    {
        return $this->migration('2026_11_12_000100_move_deleted_for_me_to_chat_room_members.php');
    }

    private function drop(): object
    {
        return $this->migration('2026_11_14_000100_drop_the_deleted_room_columns.php');
    }

    /** back to the shape of the test database: the move done, the columns and the backup gone */
    private function settle(): void
    {
        $this->move()->up();
        $this->drop()->up();
    }

    private function hasRoomColumn(string $column): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('chat_rooms', $column);
    }

    private function hiddenAt(int $room, int $user)
    {
        return DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', $user)->value('hidden_at');
    }

    public function test_old_columns_move_to_the_members_for_every_case_and_come_back_on_down(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);
        $this->seedUser(4);

        $this->move()->down();
        try {
            $oneSide = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00']);
            $otherSide = $this->makeRoom(1, 3, 'friends', ['user_2_deleted' => '2026-10-02 10:00:00']);
            $bothSides = $this->makeRoom(1, 4, 'friends', ['user_1_deleted' => '2026-10-03 10:00:00', 'user_2_deleted' => '2026-10-04 10:00:00']);
            $untouched = $this->makeRoom(2, 3);
            $this->addMember($oneSide, 1);
            $this->addMember($otherSide, 3);

            $this->move()->up();

            $this->assertTrue($this->hasRoomColumn('user_1_deleted'), 'the move leaves the old columns in place');
            $this->assertSame('2026-10-01 10:00:00', (string) $this->hiddenAt($oneSide, 1), 'user_id side, member row existed');
            $this->assertNull($this->hiddenAt($oneSide, 2));
            $this->assertSame('2026-10-02 10:00:00', (string) $this->hiddenAt($otherSide, 3), 'user_id2 side, member row existed');
            $this->assertSame('2026-10-03 10:00:00', (string) $this->hiddenAt($bothSides, 1), 'member row did not exist, it is created');
            $this->assertSame('2026-10-04 10:00:00', (string) $this->hiddenAt($bothSides, 4));
            $this->assertNull(DB::table('chat_room_members')->where('chat_room_id', $untouched)->value('hidden_at'));
            $this->assertSame(3, DB::table('f_chat__rooms_deleted_backup')->count(), 'a copy of the old values is kept until the columns are dropped');

            $this->drop()->up();

            $this->assertFalse($this->hasRoomColumn('user_1_deleted'));
            $this->assertFalse($this->hasRoomColumn('user_2_deleted'));
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('f_chat__rooms_deleted_backup'), 'the backup table goes with them');
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('chat_messages', 'user_1_deleted'), 'the columns of the messages are another thing and stay');
            $this->assertSame('2026-10-01 10:00:00', (string) $this->hiddenAt($oneSide, 1), 'the moved values stay on the members');
            $this->assertSame('2026-10-04 10:00:00', (string) $this->hiddenAt($bothSides, 4));

            $this->drop()->up();
            $this->assertFalse($this->hasRoomColumn('user_1_deleted'), 'running it again changes nothing and does not fail');

            $this->drop()->down();
            $this->assertSame('2026-10-01 10:00:00', (string) DB::table('chat_rooms')->where('id', $oneSide)->value('user_1_deleted'), 'down puts the value back from the member');
            $this->assertSame('2026-10-02 10:00:00', (string) DB::table('chat_rooms')->where('id', $otherSide)->value('user_2_deleted'));

            $this->move()->down();

            $this->assertSame('2026-10-01 10:00:00', (string) DB::table('chat_rooms')->where('id', $oneSide)->value('user_1_deleted'));
            $this->assertSame('2026-10-02 10:00:00', (string) DB::table('chat_rooms')->where('id', $otherSide)->value('user_2_deleted'));
            $both = DB::table('chat_rooms')->where('id', $bothSides)->first();
            $this->assertSame(['2026-10-03 10:00:00', '2026-10-04 10:00:00'], [(string) $both->user_1_deleted, (string) $both->user_2_deleted]);
            $this->assertNull(DB::table('chat_rooms')->where('id', $untouched)->value('user_1_deleted'));
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }

    public function test_deleting_a_conversation_hides_it_and_cuts_the_content_for_that_person_only(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2, 'friends', ['pair_key' => '1:2']);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'one');
        $last = $this->addMessage($room, 1, 'two');

        $result = app(ChatRoomService::class)->deleteChatRoom((object) ['id' => 1], 2);

        $this->assertSame(200, $result['status']);
        $this->assertArrayNotHasKey('midea', $result, 'the list of files nobody reads is not built');
        $this->assertNotNull($this->hiddenAt($room, 1));
        $this->assertNull($this->hiddenAt($room, 2));
        $this->assertSame(2, (int) DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 1)->value('cleared_seq'));
        $this->assertSame(0, (int) DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 2)->value('cleared_seq'));
        $this->assertSame(2, DB::table('chat_messages')->where('chat_room_id', $room)->count(), 'the other person keeps every message');
        $this->assertNull(DB::table('chat_messages')->where('chat_room_id', $room)->value('user_1_deleted'), 'no message is marked one by one any more');

        $this->assertCount(0, $this->decode($this->controller()->rooms($this->requestAs(1)))['data']);
        $this->assertCount(1, $this->decode($this->controller()->rooms($this->requestAs(2)))['data']);

        app(ChatRoomService::class)->deleteChatRoom((object) ['id' => 2], 1);

        $this->assertNull(ChatRoom::find($room), 'when both have deleted it, it is gone');
        $this->assertSame(0, DB::table('chat_messages')->where('chat_room_id', $room)->count());
    }

    public function test_a_newer_message_brings_the_conversation_back_for_the_person_who_deleted_it(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2, 'friends', ['pair_key' => '1:2']);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'old');
        app(ChatRoomService::class)->deleteChatRoom((object) ['id' => 1], 2);
        $this->assertCount(0, $this->decode($this->controller()->rooms($this->requestAs(1)))['data']);

        DB::table('chat_rooms')->where('id', $room)->update(['last_message_at' => now()->addMinute()]);

        $this->assertCount(1, $this->decode($this->controller()->rooms($this->requestAs(1)))['data']);
    }

    public function test_moved_deletion_cuts_the_old_history_so_it_does_not_return_when_the_other_side_writes(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00', 'last_seq' => 7]);
            $this->addMember($room, 1);
            $this->addMember($room, 2);

            $this->move()->up();

            $deleted = DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 1)->first();
            $this->assertSame(7, (int) $deleted->cleared_seq);
            $this->assertSame(7, (int) $deleted->last_read_seq);
            $other = DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 2)->first();
            $this->assertSame(0, (int) $other->cleared_seq, 'the side that did not delete keeps its history');
        } finally {
            $this->settle();
        }
    }

    public function test_a_member_who_left_keeps_the_left_status_and_gets_the_cut(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_2_deleted' => '2026-10-02 10:00:00', 'last_seq' => 4]);
            $this->addMember($room, 1);
            $this->addMember($room, 2, ['status' => 'left']);

            $this->move()->up();

            $left = DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 2)->first();
            $this->assertSame('left', $left->status);
            $this->assertSame('2026-10-02 10:00:00', (string) $left->hidden_at);
            $this->assertSame(4, (int) $left->cleared_seq);
        } finally {
            $this->settle();
        }
    }

    public function test_running_the_move_again_does_not_move_the_cut_of_a_member_already_hidden(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00', 'last_seq' => 7]);
            $this->addMember($room, 1);
            $this->move()->up();
            DB::table('chat_rooms')->where('id', $room)->update(['last_seq' => 12]);

            $this->move()->up();

            $member = DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 1)->first();
            $this->assertSame(7, (int) $member->cleared_seq, 'messages that arrived after the first move stay visible');
            $this->assertSame(7, (int) $member->last_read_seq);
            $this->assertSame('2026-10-01 10:00:00', (string) $member->hidden_at);
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }

    private function backupRoom(int $room): void
    {
        $r = DB::table('chat_rooms')->where('id', $room)->first();
        DB::table('f_chat__rooms_deleted_backup')->updateOrInsert(['chat_room_id' => $room], ['user_1_deleted' => $r->user_1_deleted, 'user_2_deleted' => $r->user_2_deleted]);
    }

    public function test_the_drop_stops_and_removes_nothing_when_a_value_has_no_copy_from_the_move(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);
        $this->move()->down();
        try {
            $moved = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00']);
            $unseen = $this->makeRoom(1, 3, 'friends', ['user_2_deleted' => '2026-10-02 10:00:00']);
            $this->move()->up();
            DB::table('f_chat__rooms_deleted_backup')->where('chat_room_id', $unseen)->delete();

            try {
                $this->drop()->up();
                $this->fail('a room the move never copied must stop the drop');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('ids ' . $unseen, $e->getMessage());
                $this->assertStringContainsString('(ids ' . $unseen . ')', $e->getMessage(), 'only the unseen room is named, not room ' . $moved);
                $this->assertStringContainsString('migrate', $e->getMessage(), 'the message says what to do');
            }

            $this->assertTrue($this->hasRoomColumn('user_1_deleted'), 'nothing was dropped');
            $this->assertTrue($this->hasRoomColumn('user_2_deleted'));
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('f_chat__rooms_deleted_backup'), 'the backup is still there');
            $this->assertSame('2026-10-02 10:00:00', (string) DB::table('chat_rooms')->where('id', $unseen)->value('user_2_deleted'), 'and so are the values');

            $this->backupRoom($unseen);
            $this->drop()->up();
            $this->assertFalse($this->hasRoomColumn('user_2_deleted'), 'once the copy is there, the drop goes through');
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }

    public function test_a_copy_that_differs_from_the_column_does_not_count(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00']);
            $this->move()->up();
            DB::table('f_chat__rooms_deleted_backup')->where('chat_room_id', $room)->update(['user_1_deleted' => '2026-09-01 10:00:00']);

            try {
                $this->drop()->up();
                $this->fail('a copy of another value must stop the drop');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('ids ' . $room, $e->getMessage());
            }
            $this->assertTrue($this->hasRoomColumn('user_1_deleted'));

            $this->backupRoom($room);
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }

    public function test_a_room_moved_and_then_opened_again_does_not_stop_the_drop(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00']);
            $this->move()->up();
            $this->assertNotNull($this->hiddenAt($room, 1));
            DB::table('chat_room_members')->where('chat_room_id', $room)->update(['hidden_at' => null]);

            $this->drop()->up();

            $this->assertFalse($this->hasRoomColumn('user_1_deleted'), 'hidden_at is empty on purpose after the conversation was opened again');
            $this->assertNull($this->hiddenAt($room, 1));
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }

    public function test_a_room_with_no_user_id_has_no_member_to_move_to_and_does_not_stop_the_drop(): void
    {
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(2, null, 'friends', ['user_id' => null, 'user_id2' => 2, 'user_1_deleted' => '2026-10-01 10:00:00']);
            $this->move()->up();
            $this->assertSame(0, DB::table('chat_room_members')->where('chat_room_id', $room)->whereNotNull('hidden_at')->count(), 'nobody to hide it for');

            $this->drop()->up();

            $this->assertFalse($this->hasRoomColumn('user_1_deleted'));
        } finally {
            $this->settle();
            DB::table('chat_rooms')->where('user_id2', 2)->whereNull('user_id')->delete();
        }
    }

    public function test_a_server_without_the_backup_table_but_with_a_value_is_stopped(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->move()->down();
        try {
            $room = $this->makeRoom(1, 2, 'friends', ['user_1_deleted' => '2026-10-01 10:00:00']);
            $this->move()->up();
            \Illuminate\Support\Facades\Schema::drop('f_chat__rooms_deleted_backup');

            try {
                $this->drop()->up();
                $this->fail('a value with no backup table at all must stop the drop');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('ids ' . $room, $e->getMessage());
            }
            $this->assertTrue($this->hasRoomColumn('user_1_deleted'));

            \Illuminate\Support\Facades\Schema::create('f_chat__rooms_deleted_backup', function ($t) {
                $t->unsignedBigInteger('chat_room_id')->primary();
                $t->dateTime('user_1_deleted')->nullable();
                $t->dateTime('user_2_deleted')->nullable();
            });
            $this->backupRoom($room);
        } finally {
            $this->settle();
            DB::table('chat_rooms')->whereIn('user_id', [1, 2])->delete();
        }
    }
}
