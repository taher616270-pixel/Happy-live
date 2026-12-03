<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Http\Controllers\SyncController;
use Modules\Chat\Http\Resources\SyncRoomResource;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Http\Services\NextServerSeqService;
use Modules\Chat\Tests\Sync\SyncTestCase;
use ReflectionMethod;

class SenderReadCursorAdvanceTest extends SyncTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.seq.driver' => 'db']);

        if (! Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function ($table) {
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('profiles')) {
            Schema::create('profiles', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('avatar')->nullable();
                $table->timestamps();
            });
        }
    }

    private function messageService(): MessageService
    {
        return app(MessageService::class);
    }

    private function controller(): SyncController
    {
        return new SyncController();
    }

    private function sendAs(int $roomId, int $userId, string $body): int
    {
        $seq = app(NextServerSeqService::class)->next($roomId);

        $messageId = DB::table('chat_messages')->insertGetId([
            'chat_room_id' => $roomId,
            'user_id'      => $userId,
            'message'      => $body,
            'server_seq'   => $seq,
            'kind'         => 'user',
            'type'         => 'message',
            'status'       => 'sended',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        DB::table('chat_rooms')->where('id', $roomId)->update([
            'last_message_id' => $messageId,
            'last_message_at' => now(),
        ]);

        $advance = new ReflectionMethod(MessageService::class, 'advanceSenderReadCursor');
        $advance->setAccessible(true);
        $advance->invoke($this->messageService(), $roomId, $userId, $seq);

        return $seq;
    }

    private function unreadCountFor(int $roomId, int $callerId): int
    {
        $room = ChatRoom::query()
            ->with(['lastMessage', 'group', 'userOne', 'userTwo'])
            ->findOrFail($roomId);

        $membership = ChatRoomMember::query()
            ->where('chat_room_id', $roomId)
            ->where('user_id', $callerId)
            ->first();

        $room->setAttribute('my_membership', $membership);

        $data = (new SyncRoomResource($room))->toArray($this->requestAs($callerId));

        return $data['unread_count'];
    }

    private function roomRowFromEndpoint(int $roomId, int $callerId): ?array
    {
        $request = $this->requestAs($callerId);

        $resolver = $request->getUserResolver();
        app('request')->setUserResolver($resolver);

        $body = $this->decode($this->controller()->rooms($request));

        foreach ($body['data'] as $row) {
            if ($row['room_id'] === $roomId) {
                return $row;
            }
        }

        return null;
    }


    public function test_sending_advances_my_read_cursor_to_my_message_seq(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);

        $seq = $this->sendAs($room, 1, 'mine');

        $this->assertSame(1, $seq, 'first message in the room is server_seq 1');
        $this->assertSame(
            1,
            (int) DB::table('chat_room_members')
                ->where('chat_room_id', $room)->where('user_id', 1)
                ->value('last_read_seq'),
            'the sender read cursor must advance to the seq they just sent'
        );
        $this->assertSame(
            1,
            (int) DB::table('chat_rooms')->where('id', $room)->value('last_seq'),
            'last_seq is bumped by the seq allocator on send'
        );
    }

    public function test_zero_unread_is_visible_through_the_live_rooms_endpoint(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);

        $this->sendAs($room, 2, 'hi');
        $this->sendAs($room, 1, 'mine');

        $row = $this->roomRowFromEndpoint($room, 1);

        $this->assertNotNull($row, 'the room must appear in the sender rooms list');
        $this->assertSame(2, $row['last_seq']);
        $this->assertSame(2, $row['my_last_read_seq']);
        $this->assertSame(0, $row['unread_count'], 'a room whose last message is mine shows 0 unread on the endpoint');
    }


    public function test_peer_still_sees_my_message_as_unread(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);
        $this->addMember($room, 1);
        $this->addMember($room, 2);

        $this->sendAs($room, 1, 'mine');

        $this->assertSame(0, $this->unreadCountFor($room, 1), 'sender sees 0');
        $this->assertSame(1, $this->unreadCountFor($room, 2), 'peer sees 1 unread');
        $this->assertSame(
            0,
            (int) DB::table('chat_room_members')
                ->where('chat_room_id', $room)->where('user_id', 2)
                ->value('last_read_seq'),
            'peer cursor untouched by the sender advance'
        );
    }


    public function test_cursor_is_monotonic_and_never_rewinds(): void
    {
        $this->seedUser(1);
        $room = $this->makeRoom(1, null);
        $this->addMember($room, 1, ['last_read_seq' => 5]);

        $advance = new ReflectionMethod(MessageService::class, 'advanceSenderReadCursor');
        $advance->setAccessible(true);
        $advance->invoke($this->messageService(), $room, 1, 3);

        $this->assertSame(
            5,
            (int) DB::table('chat_room_members')
                ->where('chat_room_id', $room)->where('user_id', 1)
                ->value('last_read_seq'),
            'GREATEST guard keeps the cursor monotonic'
        );
    }


    public function test_advance_creates_member_row_for_legacy_room(): void
    {
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(1, 2);

        $this->assertSame(
            0,
            DB::table('chat_room_members')->where('chat_room_id', $room)->where('user_id', 1)->count()
        );

        $seq = $this->sendAs($room, 1, 'first');

        $member = DB::table('chat_room_members')
            ->where('chat_room_id', $room)->where('user_id', 1)->first();

        $this->assertNotNull($member, 'the advance must firstOrCreate the missing member row');
        $this->assertSame($seq, (int) $member->last_read_seq);
        $this->assertSame('active', $member->status);
    }

}
