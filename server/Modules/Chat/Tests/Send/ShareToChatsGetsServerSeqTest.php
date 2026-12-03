<?php

namespace Modules\Chat\Tests\Send;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Jobs\SendMessageToAllUsers;

class ShareToChatsGetsServerSeqTest extends SendPathIntegrationTestCase
{
    use \Modules\Chat\Tests\Support\RecordsPusherBatches;

    protected function setUp(): void
    {
        parent::setUp();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'lan')) {
            \Illuminate\Support\Facades\Schema::table('users', fn ($table) => $table->string('lan')->nullable());
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('message_albums', 'chat_room_id')) {
            \Illuminate\Support\Facades\Schema::table('message_albums', fn ($table) => $table->unsignedBigInteger('chat_room_id')->nullable());
        }
    }

    private const WIRE = "share_card:1234:a card\n:77:Card";

    public function test_share_into_an_existing_and_a_new_conversation_is_servable_by_sync(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);
        $existing = $this->makeRoom(1, 2);
        DB::table('users')->whereIn('id', [2, 3])->update(['online' => 1]);

        $spy = $this->recordPusher();

        (new SendMessageToAllUsers(1, [2, 3], ['message' => self::WIRE, 'url' => 'https://x/y.jpg']))->handle();

        $rows = DB::table('chat_messages')->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertNotNull($row->server_seq, "room {$row->chat_room_id}: share written without server_seq is invisible to sync");
            $this->assertGreaterThan(0, (int) $row->server_seq);
        }

        foreach ($rows as $row) {
            $this->assertSame(
                (int) $row->id,
                (int) DB::table('message_albums')->where('chat_room_id', $row->chat_room_id)->value('chat_message_id'),
                'the image row points at its own message'
            );
        }

        $sent = array_values(array_filter($spy->published(), fn ($e) => $e['name'] === 'message'));
        $this->assertNotEmpty($sent, 'the share reaches Pusher as a message');
        foreach ($sent as $event) {
            $payload = is_string($event['data']) ? json_decode($event['data'], true) : $event['data'];
            $this->assertSame(
                (int) DB::table('chat_messages')->where('chat_room_id', $payload['chat_room_id'])->value('server_seq'),
                (int) $payload['server_seq'],
                'the pushed message carries the sequence the sync will serve'
            );
        }
        $this->assertNotNull(DB::table('chat_rooms')->where('id', $existing)->value('last_message_at'));

        $room = DB::table('chat_rooms')->where('id', $existing)->first();
        $this->assertSame(
            (int) DB::table('chat_messages')->where('chat_room_id', $existing)->value('server_seq'),
            (int) $room->last_seq,
            'the room counter moved with the message'
        );
    }

    public function test_second_share_into_the_same_room_gets_the_next_seq(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);

        (new SendMessageToAllUsers(1, [2], ['message' => self::WIRE, 'url' => 'https://x/y.jpg']))->handle();
        (new SendMessageToAllUsers(1, [2], ['message' => self::WIRE, 'url' => 'https://x/y.jpg']))->handle();

        $this->assertSame(
            [1, 2],
            DB::table('chat_messages')->where('chat_room_id', $room)->orderBy('id')->pluck('server_seq')->map(fn ($s) => (int) $s)->all()
        );
    }

    public function test_a_share_is_saved_with_its_sequence_when_pusher_refuses_the_publish(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $this->makeRoom(1, 2);
        DB::table('users')->where('id', 2)->update(['online' => 1]);
        $pusher = (new class {
            use \Modules\Chat\Tests\Support\PusherThatRefuses;

            public function go(): object
            {
                return $this->pusherRefuses('Over connection quota');
            }
        })->go();

        (new SendMessageToAllUsers(1, [2], ['message' => self::WIRE, 'url' => 'https://x/y.jpg']))->handle();

        $this->assertGreaterThan(0, $pusher->attempts);
        $this->assertSame([1], DB::table('chat_messages')->pluck('server_seq')->map(fn ($s) => (int) $s)->all(), 'the share is stored and sequenced even though the publish failed');
    }
}
