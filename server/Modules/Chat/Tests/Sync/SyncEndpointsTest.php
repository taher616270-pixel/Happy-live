<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Modules\Chat\Http\Controllers\SyncController;

class SyncEndpointsTest extends SyncTestCase
{
    private function controller(): SyncController
    {
        return new SyncController();
    }


    public function test_rooms_list_returns_last_seq_and_my_last_read_seq(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);

        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1, ['last_read_seq' => 2]);
        $this->addMember($room, 2);

        $this->addMessage($room, 2, 'a');
        $this->addMessage($room, 1, 'b');
        $this->addMessage($room, 2, 'c');

        $response = $this->controller()->rooms($this->requestAs(1));
        $body = $this->decode($response);

        $this->assertTrue($body['success']);
        $this->assertCount(1, $body['data']);

        $row = $body['data'][0];
        $this->assertSame($room, $row['room_id']);
        $this->assertSame(3, $row['last_seq']);
        $this->assertSame(2, $row['my_last_read_seq']);
        $this->assertSame(1, $row['unread_count']);
        $this->assertSame('dm', $row['type']);
        $this->assertSame(3, $row['last_message']['server_seq']);
        $this->assertSame('c', $row['last_message']['message']);
    }

    public function test_a_peer_without_a_name_is_listed_as_a_labelled_number_never_blank(): void
    {
        $this->seedUser(1);
        DB::table('users')->insert(['id' => 2, 'name' => null]);
        DB::table('users')->insert(['id' => 3, 'name' => '   ']);
        $this->seedUser(4, 'Dina B');

        foreach ([2, 3, 4] as $peer) {
            $chat = $this->makeRoom(1, $peer);
            $this->addMember($chat, 1);
            $this->addMember($chat, $peer);
            $this->addMessage($chat, $peer, 'hi');
        }

        $titles = collect($this->decode($this->controller()->rooms($this->requestAs(1)))['data'])->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['User #2', 'User #3', 'Dina B'], $titles);
    }

    public function test_the_last_message_and_the_pulled_messages_carry_the_sender_name(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Lina K');
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'hi');

        $row = $this->decode($this->controller()->rooms($this->requestAs(1)))['data'][0];
        $this->assertSame('Lina K', $row['last_message']['sender_name']);

        $pulled = $this->decode($this->controller()->messages($this->requestAs(1, ['since_seq' => 0]), $room))['data'];
        $this->assertSame('Lina K', $pulled[0]['sender_name']);
    }

    public function test_the_pulled_messages_say_how_many_minutes_an_edit_may_wait_in_this_room(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Lina K');
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'hi');
        $window = fn () => $this->decode($this->controller()->messages($this->requestAs(1, ['since_seq' => 0]), $room))['paginates']['edit_window_minutes'];

        $this->assertSame(15, $window(), 'the panel number when the panel has not set one');

        (new \App\Services\SettingsService())->set(\Modules\Chat\Support\MessageEdit::KEY, '45');
        $this->assertSame(45, $window());

        (new \App\Services\SettingsService())->set(\Modules\Chat\Support\MessageEdit::KEY, '0');
        $this->assertSame(0, $window(), 'editing is off, and the phone is told so');
    }

    public function test_the_sender_name_of_a_deleted_message_a_removed_user_and_an_empty_user_id(): void
    {
        $this->seedUser(1, 'Mona');
        $this->seedUser(2, 'Lina K');
        $this->seedUser(3, 'Soon Gone');
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'deleted for everyone', ['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        $this->addMessage($room, 3, 'from a removed user');
        $this->addMessage($room, 2, 'no sender', ['user_id' => null]);
        DB::table('users')->where('id', 3)->delete();

        $pulled = $this->decode($this->controller()->messages($this->requestAs(1, ['since_seq' => 0]), $room))['data'];

        $this->assertCount(2, $pulled, 'what a removed user wrote goes with him');
        $this->assertSame('Lina K', $pulled[0]['sender_name']);
        $this->assertNull($pulled[0]['message'], 'the text of a message deleted for everyone never travels');
        $this->assertNull($pulled[1]['sender_name']);
        $this->assertNull($pulled[1]['sender_id']);
    }

    public function test_rooms_list_only_returns_callers_rooms(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);

        $mine = $this->makeRoom(1, 2, 'friends', ['last_message_at' => now()]);
        $this->addMember($mine, 1);
        $this->addMember($mine, 2);

        $theirs = $this->makeRoom(2, 3, 'friends', ['last_message_at' => now()]);
        $this->addMember($theirs, 2);
        $this->addMember($theirs, 3);

        $body = $this->decode($this->controller()->rooms($this->requestAs(1)));

        $ids = array_column($body['data'], 'room_id');
        $this->assertSame([$mine], $ids);
    }

    public function test_rooms_list_keyset_pagination_with_before_room_id(): void
    {
        $this->seedUser(1);
        $roomIds = [];
        for ($i = 0; $i < 5; $i++) {
            $r = $this->makeRoom(1, null, 'friends', ['last_message_at' => now()]);
            $this->addMember($r, 1);
            $roomIds[] = $r;
        }

        $page1 = $this->decode($this->controller()->rooms($this->requestAs(1, ['limit' => 2])));
        $this->assertCount(2, $page1['data']);
        $this->assertTrue($page1['paginates']['has_more']);
        $this->assertSame([$roomIds[4], $roomIds[3]], array_column($page1['data'], 'room_id'));

        $cursor = $page1['paginates']['next_before_room_id'];
        $this->assertSame($roomIds[3], $cursor);

        $page2 = $this->decode($this->controller()->rooms($this->requestAs(1, [
            'limit' => 2,
            'before_room_id' => $cursor,
        ])));
        $this->assertSame([$roomIds[2], $roomIds[1]], array_column($page2['data'], 'room_id'));
        $this->assertTrue($page2['paginates']['has_more']);

        $page3 = $this->decode($this->controller()->rooms($this->requestAs(1, [
            'limit' => 2,
            'before_room_id' => $page2['paginates']['next_before_room_id'],
        ])));
        $this->assertSame([$roomIds[0]], array_column($page3['data'], 'room_id'));
        $this->assertFalse($page3['paginates']['has_more']);
        $this->assertNull($page3['paginates']['next_before_room_id']);
    }

    public function test_rooms_list_reports_the_total_of_only_the_callers_rooms_on_every_page(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);
        $first = null;
        for ($i = 0; $i < 3; $i++) {
            $r = $this->makeRoom(1, null, 'friends', ['last_message_at' => now()]);
            $this->addMember($r, 1);
            $first ??= $r;
        }
        for ($i = 0; $i < 4; $i++) {
            $r = $this->makeRoom(2, 3, 'friends', ['last_message_at' => now()]);
            $this->addMember($r, 2);
            $this->addMember($r, 3);
        }

        $page1 = $this->decode($this->controller()->rooms($this->requestAs(1, ['limit' => 2])));
        $this->assertSame(3, $page1['paginates']['total_rooms']);

        $page2 = $this->decode($this->controller()->rooms($this->requestAs(1, [
            'limit' => 2,
            'before_room_id' => $page1['paginates']['next_before_room_id'],
        ])));
        $this->assertNull($page2['paginates']['total_rooms'], 'only the first page counts the rooms');
    }

    public function test_rooms_list_falls_back_to_legacy_participant_columns(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMessage($room, 2, 'legacy');

        $body = $this->decode($this->controller()->rooms($this->requestAs(1)));

        $this->assertCount(1, $body['data']);
        $this->assertSame($room, $body['data'][0]['room_id']);
        $this->assertSame(0, $body['data'][0]['my_last_read_seq']);
        $this->assertSame(1, $body['data'][0]['unread_count']);
    }


    public function test_messages_404_for_missing_room(): void
    {
        $this->seedUser(1);
        $response = $this->controller()->messages($this->requestAs(1), 999999);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_messages_forbidden_for_non_member(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);

        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 1, 'secret');

        $response = $this->controller()->messages($this->requestAs(3), $room);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertFalse($this->decode($response)['success']);
    }

    public function test_banned_member_is_not_allowed(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2, 'group');
        $this->addMember($room, 1);
        $this->addMember($room, 2, ['status' => 'banned']);
        $this->addMessage($room, 1, 'x');

        $response = $this->controller()->messages($this->requestAs(2), $room);
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_muted_member_can_still_read(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2, 'group');
        $this->addMember($room, 1);
        $this->addMember($room, 2, ['status' => 'muted']);
        $this->addMessage($room, 1, 'hello');

        $response = $this->controller()->messages($this->requestAs(2, ['since_seq' => 0]), $room);
        $this->assertSame(200, $response->getStatusCode());
        $body = $this->decode($response);
        $this->assertSame([1], array_column($body['data'], 'server_seq'));
    }

    public function test_left_member_room_excluded_from_rooms_list(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2, ['status' => 'left']);
        $this->addMessage($room, 1, 'x');

        $body = $this->decode($this->controller()->rooms($this->requestAs(2)));
        $this->assertCount(0, $body['data']);

        $body1 = $this->decode($this->controller()->rooms($this->requestAs(1)));
        $this->assertCount(1, $body1['data']);
    }


    public function test_messages_since_seq_returns_ascending_after_seq(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);

        foreach (['a', 'b', 'c', 'd', 'e'] as $m) {
            $this->addMessage($room, 1, $m);
        }

        $body = $this->decode($this->controller()->messages(
            $this->requestAs(1, ['since_seq' => 2]),
            $room
        ));

        $seqs = array_column($body['data'], 'server_seq');
        $this->assertSame([3, 4, 5], $seqs, 'since_seq returns server_seq > N, ascending');
        $this->assertSame('since', $body['paginates']['mode']);
        $this->assertSame(5, $body['paginates']['room_last_seq']);
    }


    public function test_messages_before_seq_returns_descending_older(): void
    {
        $this->seedUser(1);
        $room = $this->makeRoom(1, null);
        $this->addMember($room, 1);
        for ($i = 0; $i < 6; $i++) {
            $this->addMessage($room, 1, "m{$i}");
        }

        $body = $this->decode($this->controller()->messages(
            $this->requestAs(1, ['before_seq' => 5, 'limit' => 30]),
            $room
        ));

        $this->assertSame([4, 3, 2, 1], array_column($body['data'], 'server_seq'));
        $this->assertSame('before', $body['paginates']['mode']);
    }

    public function test_messages_only_include_sequenced_rows(): void
    {
        $this->seedUser(1);
        $room = $this->makeRoom(1, null);
        $this->addMember($room, 1);

        DB::table('chat_messages')->insert([
            'chat_room_id' => $room, 'user_id' => 1, 'message' => 'unsequenced',
            'server_seq' => null, 'status' => 'sended', 'type' => 'message',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addMessage($room, 1, 'sequenced');

        $body = $this->decode($this->controller()->messages(
            $this->requestAs(1, ['since_seq' => 0]),
            $room
        ));

        $this->assertSame([1], array_column($body['data'], 'server_seq'));
        $this->assertCount(1, $body['data']);
    }

    public function test_a_message_deleted_for_everyone_leaves_no_words_and_no_files_in_the_sync(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $gone = $this->addMessage($room, 1, 'secret words', ['user_1_deleted' => now(), 'user_2_deleted' => now()]);
        DB::table('message_albums')->insert(['chat_room_id' => $room, 'chat_message_id' => $gone['id'], 'user_id' => 1, 'file' => 'pre-sign/secret.jpg', 'type' => 'img', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([1, 2] as $viewer) {
            $row = $this->decode($this->controller()->messages($this->requestAs($viewer, ['since_seq' => 0]), $room))['data'][0];
            $this->assertNull($row['message'], "viewer $viewer must not read the words");
            $this->assertNull($row['albums'], "viewer $viewer must not get the file");
            $this->assertTrue($row['sender_deleted'] && $row['receiver_deleted']);
        }
        $last = $this->decode($this->controller()->rooms($this->requestAs(2)))['data'][0]['last_message'];
        $this->assertNull($last['message']);
    }

    public function test_a_message_deleted_for_me_is_blank_for_its_owner_only(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 1, 'sent by one', ['user_1_deleted' => now()]);
        $this->addMessage($room, 1, 'sent by one again', ['user_2_deleted' => now()]);

        $one = $this->decode($this->controller()->messages($this->requestAs(1, ['since_seq' => 0]), $room))['data'];
        $two = $this->decode($this->controller()->messages($this->requestAs(2, ['since_seq' => 0]), $room))['data'];

        $this->assertSame([null, 'sent by one again'], array_column($one, 'message'));
        $this->assertSame(['sent by one', null], array_column($two, 'message'));
    }

    public function test_a_deleted_conversation_stays_out_of_the_rooms_list_until_a_newer_message(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);
        $this->addMessage($room, 2, 'before');
        DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 1)->update(['hidden_at' => now()->addSecond()]);
        DB::table('chat_rooms')->where('id', $room)->update(['last_message_at' => now()]);

        $this->assertCount(0, $this->decode($this->controller()->rooms($this->requestAs(1)))['data']);
        $this->assertCount(1, $this->decode($this->controller()->rooms($this->requestAs(2)))['data'], 'the other side keeps it');

        DB::table('chat_rooms')->where('id', $room)->update(['last_message_at' => now()->addMinute()]);
        $this->assertCount(1, $this->decode($this->controller()->rooms($this->requestAs(1)))['data']);
    }
}
