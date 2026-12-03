<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Http\Resources\ChatMessageResource;
use Modules\Chat\Http\Resources\SyncMessageResource;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Support\MediaUrl;
use Tests\TestCase;

final class ChatSendAndMediaShapeTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    public function test_a_send_that_breaks_before_its_seq_leaves_no_row_and_no_file_rows(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($me);

        $this->partialMock(MessageService::class, function (MockInterface $m) {
            $m->shouldReceive('handleFileUpload')->once()->andReturnUsing(function ($request, $room, $message) {
                MessageAlbum::create(['chat_room_id' => $room->id, 'chat_message_id' => $message->id, 'user_id' => $message->user_id, 'file' => 'Chat/x.mp4', 'type' => 'video']);
                throw new \RuntimeException('the file could not be processed');
            });
        });

        $this->postJson('api/Chat-Message', ['user_id' => $other->id, 'message' => 'a video', 'type' => 'video'])->assertStatus(500);

        $this->assertSame(0, ChatMessage::where('user_id', $me->id)->count(), 'no message row without a seq stays');
        $this->assertSame(0, MessageAlbum::where('user_id', $me->id)->count());
    }

    public function test_a_message_that_has_its_seq_is_kept_even_if_a_later_step_breaks(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        $room = ChatRoom::create(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends']);
        $kept = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $me->id, 'message' => 'kept', 'type' => 'text', 'server_seq' => 1]);

        app(\Modules\Chat\Http\Services\ChatService::class)->discardIfUnsequenced((int) $kept->id);

        $this->assertNotNull(ChatMessage::find($kept->id));
    }

    public function test_a_normal_send_gets_its_seq(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($me);

        $this->postJson('api/Chat-Message', ['user_id' => $other->id, 'message' => 'hello'])->assertOk();

        $this->assertNotNull(ChatMessage::where('user_id', $me->id)->value('server_seq'));
    }

    public function test_a_path_a_full_address_of_this_disk_and_a_foreign_address_leave_the_api_in_one_shape(): void
    {
        $disk = rtrim((string) getDriverUrl(), '/');

        $this->assertSame('Chat/chat_7/photo.png', MediaUrl::of('Chat/chat_7/photo.png'));
        $this->assertSame('Chat/chat_7/photo.png', MediaUrl::of('/Chat/chat_7/photo.png'));
        if ($disk !== '') {
            $this->assertSame('Chat/chat_7/photo.png', MediaUrl::of($disk . '/Chat/chat_7/photo.png'));
        }
        $this->assertSame('https://cdn.example.com/a/b.png', MediaUrl::of('https://cdn.example.com/a/b.png'));
        $this->assertNull(MediaUrl::of(null));
        $this->assertNull(MediaUrl::of('  '));
    }

    public function test_both_message_resources_carry_the_file_and_the_frame_in_the_same_shape(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        $room = ChatRoom::create(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends']);
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $me->id, 'message' => null, 'type' => 'img', 'server_seq' => 1]);
        MessageAlbum::create(['chat_room_id' => $room->id, 'chat_message_id' => $message->id, 'user_id' => $me->id, 'file' => 'Chat/chat_' . $room->id . '/photo.png', 'type' => 'img']);
        MessageAlbum::create(['chat_room_id' => $room->id, 'chat_message_id' => $message->id, 'user_id' => $me->id, 'file' => rtrim((string) getDriverUrl(), '/') . '/Chat/chat_' . $room->id . '/owner.png', 'frame' => 'Chat/chat_' . $room->id . '/frame.jpg', 'type' => 'video']);
        $message = ChatMessage::with(['albums', 'reacts'])->find($message->id);
        Sanctum::actingAs($me);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $me);

        foreach ([(new SyncMessageResource($message))->toArray($request)['albums'], (new ChatMessageResource($message))->toArray($request)['albums']] as $albums) {
            foreach ($albums as $album) {
                $this->assertStringStartsWith('Chat/chat_' . $room->id . '/', $album['file'], 'a path on the disk, whatever way it was written down');
                $this->assertTrue($album['frame'] === null || str_starts_with($album['frame'], 'Chat/chat_'));
            }
        }
    }

    public function test_the_sync_of_a_reply_carries_the_quoted_message_like_the_send_does(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        $room = ChatRoom::create(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends']);
        $original = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $other->id, 'message' => 'where are you', 'type' => 'text', 'server_seq' => 1]);
        $reply = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $me->id, 'message' => 'on my way', 'type' => 'text', 'server_seq' => 2]);
        \Modules\Chat\Entities\MessageReplay::create(['message_id' => $reply->id, 'from_message_id' => $original->id]);
        Sanctum::actingAs($me);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $me);

        $sync = (new SyncMessageResource(ChatMessage::with(['albums', 'reacts'])->find($reply->id)))->toArray($request);
        $sent = (new ChatMessageResource(ChatMessage::find($reply->id)))->toArray($request);

        $this->assertSame($original->id, $sync['replay']['message_id']);
        $this->assertSame('where are you', $sync['replay']['message']);
        $this->assertSame($other->id, $sync['replay']['message_user_id']);
        $this->assertSame($sent['replay']['message_id'], $sync['replay']['message_id']);
        $this->assertArrayNotHasKey('page', $sent['replay'], 'the page of a reply (a count per reply) is not sent: the phone jumps by message id');
        $plain = (new SyncMessageResource(ChatMessage::find($original->id)))->toArray($request);
        $this->assertNull($plain['replay']);
    }
}
