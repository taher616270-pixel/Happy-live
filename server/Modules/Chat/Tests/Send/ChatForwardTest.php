<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/** "Forward": a copy of a message the sender can read, marked forwarded, files by reference. */
final class ChatForwardTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private User $sender;

    private User $peer;

    private User $third;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        $this->third = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    private function sendTo(User $to, array $body, string $key)
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/Chat-Message', ['user_id' => $to->id] + $body);
    }

    private function row(string $key): ?object
    {
        return DB::table('chat_messages')->where('client_key', $key)->first();
    }

    public function test_a_forwarded_text_is_a_copy_marked_forwarded_in_the_other_conversation(): void
    {
        $this->sendTo($this->peer, ['message' => 'meet at nine'], 'fw-src-1')->assertSuccessful();
        $source = $this->row('fw-src-1');

        $response = $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-1');

        $response->assertSuccessful();
        $copy = $this->row('fw-copy-1');
        $this->assertSame('meet at nine', $copy->message);
        $this->assertSame(1, (int) $copy->forwarded);
        $this->assertNotSame((int) $source->chat_room_id, (int) $copy->chat_room_id);
        $this->assertTrue((bool) $response->json('message.forwarded'), 'the sender sees the label too');
        $this->assertSame(0, (int) $source->forwarded, 'the original is not marked');
    }

    public function test_a_forwarded_picture_is_its_own_copy_in_the_new_conversation_folder_and_survives_the_original_being_removed(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        Storage::disk('public')->put('chat/fw.jpg', 'pixels');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/fw.jpg');
        $this->sendTo($this->peer, ['type' => 'image', 'file' => 'chat/fw.jpg', 'message' => 'the beach'], 'fw-src-2')->assertSuccessful();
        $source = $this->row('fw-src-2');

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-2')->assertSuccessful();

        $copy = $this->row('fw-copy-2');
        $this->assertSame('img', $copy->type);
        $this->assertSame('the beach', $copy->message);
        $file = (string) DB::table('message_albums')->where('chat_message_id', $copy->id)->value('file');
        $this->assertNotSame('chat/fw.jpg', $file);
        $this->assertStringStartsWith(\Modules\Chat\Entities\ChatRoom::mediaDir((int) $copy->chat_room_id) . '/', $file);
        Storage::disk('public')->delete('chat/fw.jpg');
        $this->assertSame('pixels', Storage::disk('public')->get($file), 'the forwarded message keeps its own file');
    }

    public function test_a_message_from_a_conversation_the_sender_is_not_in_cannot_be_forwarded(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($this->peer);
        $this->sendTo($other, ['message' => 'private words'], 'fw-src-3')->assertSuccessful();
        $source = $this->row('fw-src-3');

        Sanctum::actingAs($this->sender);
        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-3')->assertStatus(422)->assertSee('forward_of');

        $this->assertNull($this->row('fw-copy-3'), 'a refused forward leaves no message behind, and no private words leak');
        $this->assertSame(0, DB::table('chat_messages')->where('user_id', $this->sender->id)->where('message', 'private words')->count());
    }

    public function test_the_forwarded_mark_reaches_the_sync_list_and_the_conversation_card(): void
    {
        $this->sendTo($this->peer, ['message' => 'meet at nine'], 'fw-src-sync')->assertSuccessful();
        $source = $this->row('fw-src-sync');
        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-sync')->assertSuccessful();
        $copy = $this->row('fw-copy-sync');

        $sync = $this->getJson('api/v1/rooms/' . $copy->chat_room_id . '/messages')->assertSuccessful()->json('data');
        $mine = collect($sync)->firstWhere('id', $copy->id);
        $this->assertTrue($mine['forwarded'], 'the sync list marks it');
        $this->assertFalse(collect($this->getJson('api/v1/rooms/' . $source->chat_room_id . '/messages')->json('data'))->firstWhere('id', $source->id)['forwarded'], 'the original is not marked');

        $rooms = $this->getJson('api/v1/sync/rooms')->assertSuccessful()->json('data');
        $lastOfThird = collect($rooms)->firstWhere('room_id', $copy->chat_room_id)['last_message'] ?? null;
        $this->assertTrue($lastOfThird['forwarded'] ?? false, 'the room list last message marks it');

        $card = $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-card')->assertSuccessful()->json();
        $this->assertTrue((bool) data_get($card, 'card.last_message.forwarded', data_get($card, 'data.card.last_message.forwarded')), 'the conversation card marks it');
    }

    public function test_the_refusal_is_worded_in_the_users_language(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($this->peer);
        $this->sendTo($other, ['message' => 'private words'], 'fw-src-ar')->assertSuccessful();
        $source = $this->row('fw-src-ar');
        Sanctum::actingAs($this->sender);

        \App\Models\Language::updateOrCreate(['code' => 'ar'], ['name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'is_enabled' => true]);
        \App\Models\Language::flushRegistry();

        $response = $this->withHeader('Accept-Language', 'ar')->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-ar');

        $response->assertStatus(422);
        $this->assertStringContainsString('لا يمكن تحويل هذه الرسالة', json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_message_deleted_for_everyone_cannot_be_forwarded(): void
    {
        $this->sendTo($this->peer, ['message' => 'oops'], 'fw-src-4')->assertSuccessful();
        $source = $this->row('fw-src-4');
        DB::table('chat_messages')->where('id', $source->id)->update(['user_1_deleted' => now(), 'user_2_deleted' => now()]);

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-4')->assertStatus(422);
        $this->assertNull($this->row('fw-copy-4'));
    }

    public function test_a_picture_cannot_be_forwarded_while_pictures_are_switched_off(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        Storage::disk('public')->put('chat/off.jpg', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/off.jpg');
        $this->sendTo($this->peer, ['type' => 'image', 'file' => 'chat/off.jpg'], 'fw-src-5')->assertSuccessful();
        $source = $this->row('fw-src-5');
        (new \App\Services\SettingsService())->set(\Modules\Chat\Support\ChatMediaLimits::TYPES_KEY, 'video,pdf');

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-5')->assertStatus(422);

        $this->assertNull($this->row('fw-copy-5'));
    }

    public function test_a_failure_after_the_files_were_copied_removes_the_copies_and_the_message(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        Storage::disk('public')->put('pre-sign/orphan.jpg', 'pixels');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'pre-sign/orphan.jpg');
        $this->sendTo($this->peer, ['type' => 'image', 'file' => 'pre-sign/orphan.jpg'], 'fw-src-orphan')->assertSuccessful();
        $source = $this->row('fw-src-orphan');
        $this->assertSame([], Storage::disk('public')->allFiles('Chat'), 'nothing is in the chat folders before the forward');
        $this->app->bind(\Modules\Chat\Http\Services\MessageService::class, ForwardFailsAfterCopyMessageService::class);
        // the route keeps the controller it built for the first request, which holds the real service
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            (new \ReflectionProperty(\Illuminate\Routing\Route::class, 'controller'))->setValue($route, null);
        }

        try {
            $this->withoutExceptionHandling()->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-orphan');
            $this->fail('the failure should surface');
        } catch (\RuntimeException) {
        }

        $this->assertNull($this->row('fw-copy-orphan'), 'the message row is gone');
        $this->assertSame([], Storage::disk('public')->allFiles('Chat'), 'and so are the files copied for it');
        $this->assertTrue(Storage::disk('public')->exists('pre-sign/orphan.jpg'), 'the original is untouched');
    }

    /** @param  list<array{file: string, type: string, frame?: string}>  $albums  stored files (already on the fake disk) the source message carries */
    private function sourceWith(string $type, array $albums, string $key, bool $register = true): object
    {
        $this->sendTo($this->peer, ['message' => 'x'], $key)->assertSuccessful();
        $source = $this->row($key);
        DB::table('chat_messages')->where('id', $source->id)->update(['type' => $type]);
        foreach ($albums as $album) {
            \Modules\Chat\Entities\MessageAlbum::create([
                'chat_room_id' => $source->chat_room_id, 'chat_message_id' => $source->id, 'user_id' => $this->sender->id,
                'file' => $album['file'], 'type' => $album['type'], 'frame' => $album['frame'] ?? null,
            ]);
            foreach ($register ? array_filter([$album['file'], $album['frame'] ?? null]) : [] as $path) {
                \Modules\Chat\Support\ChatUploads::record($this->sender->id, $path);
            }
        }

        return $source;
    }

    public function test_when_the_second_file_cannot_be_copied_the_first_copy_is_removed(): void
    {
        $real = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $real->put('pre-sign/a.jpg', 'one');
        $real->put('pre-sign/b.jpg', 'two');
        $source = $this->sourceWith('img', [['file' => 'pre-sign/a.jpg', 'type' => 'img'], ['file' => 'pre-sign/b.jpg', 'type' => 'img']], 'fw-src-two');
        $copies = 0;
        $spy = \Mockery::mock($real)->makePartial();
        $spy->shouldReceive('copy')->andReturnUsing(function ($from, $to) use (&$copies, $real) {
            if (++$copies === 2) {
                throw new \RuntimeException('disk full');
            }

            return $real->copy($from, $to);
        });
        Storage::set('public', $spy);

        try {
            $this->withoutExceptionHandling()->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-two');
            $this->fail('the failure should surface');
        } catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }

        $this->assertSame(2, $copies, 'the second copy was reached');
        $this->assertNull($this->row('fw-copy-two'));
        $this->assertSame([], $real->allFiles('Chat'), 'the first copy did not stay behind');
    }

    public function test_the_thumbnail_of_a_forwarded_video_is_its_own_copy_too(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $disk->put('pre-sign/v.mp4', 'film');
        $disk->put('pre-sign/v.jpg', 'still');
        $source = $this->sourceWith('video', [['file' => 'pre-sign/v.mp4', 'type' => 'video', 'frame' => 'pre-sign/v.jpg']], 'fw-src-video');

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-video')->assertSuccessful();

        $copy = $this->row('fw-copy-video');
        $album = DB::table('message_albums')->where('chat_message_id', $copy->id)->first();
        $folder = \Modules\Chat\Entities\ChatRoom::mediaDir((int) $copy->chat_room_id) . '/';
        $this->assertStringStartsWith($folder, (string) $album->file);
        $this->assertStringStartsWith($folder, (string) $album->frame, 'the thumbnail is copied into the new room folder, not pointed at');
        $disk->delete(['pre-sign/v.mp4', 'pre-sign/v.jpg']);
        $this->assertSame('still', $disk->get((string) $album->frame), 'it lives on after the original is gone');
    }

    public function test_a_refused_forward_does_not_even_make_the_message_row(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $disk->put('pre-sign/off.jpg', 'x');
        $source = $this->sourceWith('img', [['file' => 'pre-sign/off.jpg', 'type' => 'img']], 'fw-src-nowrite');
        (new \App\Services\SettingsService())->set(\Modules\Chat\Support\ChatMediaLimits::TYPES_KEY, 'video,pdf');
        $inserts = 0;
        DB::listen(function ($query) use (&$inserts) {
            if (str_starts_with(strtolower($query->sql), 'insert into `chat_messages`')) {
                $inserts++;
            }
        });

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-nowrite')->assertStatus(422);

        $this->assertSame(0, $inserts, 'the check ran before anything was written, not by writing and then undoing');
    }

    public function test_a_stored_file_outside_the_chat_folders_that_nobody_uploaded_through_the_chat_is_not_copied(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $disk->put('secret/other.txt', 'not for the chat');
        foreach (['secret/other.txt', 'Chat/../secret/other.txt'] as $n => $outside) {
            $source = $this->sourceWith('img', [['file' => $outside, 'type' => 'img']], 'fw-src-out-' . $n, register: false);

            $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-out-' . $n)->assertStatus(422);

            $this->assertNull($this->row('fw-copy-out-' . $n));
        }
        $this->assertSame([], $disk->allFiles('Chat'), 'nothing was copied out of the folder');
    }

    public function test_a_file_in_the_chat_media_folder_is_copied_without_being_registered(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $disk->put('Chat/chat_1/own.jpg', 'pixels');
        $source = $this->sourceWith('img', [['file' => 'Chat/chat_1/own.jpg', 'type' => 'img']], 'fw-src-in', register: false);

        $this->sendTo($this->third, ['forward_of' => $source->id], 'fw-copy-in')->assertSuccessful();

        $file = (string) DB::table('message_albums')->where('chat_message_id', $this->row('fw-copy-in')->id)->value('file');
        $this->assertSame('pixels', $disk->get($file));
    }

    public function test_the_copy_step_itself_refuses_a_file_outside_the_chat_folders(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $disk->put('secret/other.txt', 'not for the chat');
        $copy = new \ReflectionMethod(\Modules\Chat\Http\Services\MessageService::class, 'copyStoredFile');
        $copied = [];

        try {
            $copy->invokeArgs(app(\Modules\Chat\Http\Services\MessageService::class), ['secret/other.txt', 5, &$copied]);
            $this->fail('a file outside the chat folders must not be copied');
        } catch (\RuntimeException $e) {
            $this->assertSame('The file to forward could not be read', $e->getMessage());
        }

        $this->assertSame([], $copied);
        $this->assertSame([], $disk->allFiles('Chat'));
    }
}

/** The real service, whose last step (the push and the counters after the files are copied) fails. */
final class ForwardFailsAfterCopyMessageService extends \Modules\Chat\Http\Services\MessageService
{
    public function handleMessage($request, $message, $user, $user2, $chatRoom)
    {
        throw new \RuntimeException('push is down');
    }
}
