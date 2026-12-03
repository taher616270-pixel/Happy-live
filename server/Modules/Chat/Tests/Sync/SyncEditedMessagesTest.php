<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Modules\Chat\Http\Controllers\SyncController;

/**
 * A person who was offline when a post was edited gets it in the sync: the page carries `edited_at` of its rows, and a call that
 * says `edited_since` also gets, in `edits`, the rows it already holds that were edited from that time on; `server_time` is the next cursor.
 */
class SyncEditedMessagesTest extends SyncTestCase
{
    private function pull(int $userId, int $room, array $query): array
    {
        return $this->decode((new SyncController())->messages($this->requestAs($userId, $query), $room));
    }

    private function scene(): array
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);

        return [$room, $this->addMessage($room, 1, 'one'), $this->addMessage($room, 1, 'two'), $this->addMessage($room, 1, 'three')];
    }

    public function test_a_row_held_before_the_cursor_and_edited_after_it_comes_in_edits(): void
    {
        [$room, $one] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['message' => 'one changed', 'edited_at' => now()]);

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => now()->subMinute()->timestamp]);

        $this->assertSame([], $body['data']);
        $this->assertCount(1, $body['edits']);
        $this->assertSame($one['id'], $body['edits'][0]['id']);
        $this->assertSame('one changed', $body['edits'][0]['message']);
        $this->assertNotNull($body['edits'][0]['edited_at']);
        $this->assertGreaterThanOrEqual(now()->subMinute()->timestamp, $body['paginates']['server_time']);
    }

    public function test_an_edit_older_than_the_cursor_is_not_sent_again(): void
    {
        [$room, $one] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['edited_at' => now()->subHour()]);

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => now()->subMinutes(5)->timestamp]);

        $this->assertSame([], $body['edits']);
    }

    public function test_without_edited_since_nothing_extra_is_sent_and_the_page_rows_carry_edited_at(): void
    {
        [$room, $one] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['message' => 'one changed', 'edited_at' => now()]);

        $body = $this->pull(2, $room, ['since_seq' => 0]);

        $this->assertSame([], $body['edits']);
        $this->assertNotNull($body['data'][0]['edited_at']);
        $this->assertNull($body['data'][1]['edited_at']);
    }

    public function test_the_rows_past_the_cursor_are_in_the_page_not_in_edits(): void
    {
        [$room, , , $three] = $this->scene();
        DB::table('chat_messages')->where('id', $three['id'])->update(['edited_at' => now()]);

        $body = $this->pull(2, $room, ['since_seq' => 2, 'edited_since' => 0]);

        $this->assertSame([$three['id']], array_column($body['data'], 'id'));
        $this->assertSame([], $body['edits']);
    }

    private function editMany(int $room, int $count, int $at): array
    {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $m = $this->addMessage($room, 1, "m{$i}");
            DB::table('chat_messages')->where('id', $m['id'])->update(['message' => "e{$i}", 'edited_at' => date('Y-m-d H:i:s', $at + intdiv($i, 3))]);
            $ids[] = $m['id'];
        }

        return $ids;
    }

    public function test_more_than_a_hundred_edits_say_so_and_the_cursor_gets_every_one_even_inside_one_second(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $ids = $this->editMany($room, 250, 1800000000);
        $last = (int) DB::table('chat_rooms')->where('id', $room)->value('last_seq');

        $got = [];
        $query = ['since_seq' => $last, 'edited_since' => 0];
        for ($page = 0; $page < 10; $page++) {
            $body = $this->pull(2, $room, $query);
            $this->assertLessThanOrEqual(100, count($body['edits']));
            $got = array_merge($got, array_column($body['edits'], 'id'));
            if (!$body['paginates']['edits_has_more']) {
                break;
            }
            $this->assertSame($body['edits'][99]['id'], $body['paginates']['edits_cursor']['id']);
            $query = ['since_seq' => $last, 'edited_since' => $body['paginates']['edits_cursor']['edited_at'], 'edited_after_id' => $body['paginates']['edits_cursor']['id']];
        }

        $this->assertSame($ids, $got, 'all 250 edits, in order, none twice, none missed');
        $this->assertFalse($body['paginates']['edits_has_more']);
    }

    public function test_exactly_a_hundred_edits_do_not_say_there_is_more(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->editMany($room, 100, 1800000000);

        $body = $this->pull(2, $room, ['since_seq' => 100, 'edited_since' => 0]);

        $this->assertCount(100, $body['edits']);
        $this->assertFalse($body['paginates']['edits_has_more']);
    }

    public function test_an_edit_made_exactly_at_the_cursor_second_is_sent_and_one_a_second_before_is_not(): void
    {
        [$room, $one, $two] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['edited_at' => date('Y-m-d H:i:s', 1800000000)]);
        DB::table('chat_messages')->where('id', $two['id'])->update(['edited_at' => date('Y-m-d H:i:s', 1799999999)]);

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => 1800000000]);

        $this->assertSame([$one['id']], array_column($body['edits'], 'id'));
    }

    public function test_the_cursor_with_an_id_skips_what_was_already_sent_in_that_second(): void
    {
        [$room, $one, $two] = $this->scene();
        foreach ([$one, $two] as $m) {
            DB::table('chat_messages')->where('id', $m['id'])->update(['edited_at' => date('Y-m-d H:i:s', 1800000000)]);
        }

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => 1800000000, 'edited_after_id' => $one['id']]);

        $this->assertSame([$two['id']], array_column($body['edits'], 'id'));
    }

    public function test_a_row_before_what_the_person_cleared_is_not_sent(): void
    {
        [$room, $one] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['edited_at' => now()]);
        DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 2)->update(['cleared_seq' => 2]);

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => 0]);

        $this->assertSame([], $body['edits']);
    }

    public function test_an_edited_row_deleted_for_everyone_leaves_no_words(): void
    {
        [$room, $one] = $this->scene();
        DB::table('chat_messages')->where('id', $one['id'])->update(['message' => 'secret', 'edited_at' => now(), 'user_1_deleted' => now(), 'user_2_deleted' => now()]);

        $body = $this->pull(2, $room, ['since_seq' => 3, 'edited_since' => 0]);

        $this->assertNull($body['edits'][0]['message']);
        $this->assertNull($body['edits'][0]['edited_at']);
    }
}
