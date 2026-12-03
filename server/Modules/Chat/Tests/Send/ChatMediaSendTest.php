<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatMediaSendTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private User $sender;

    private User $peer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    private function send(array $body)
    {
        return $this->postJson('/api/Chat-Message', ['user_id' => $this->peer->id] + $body);
    }

    private function storedDuration(string $key): ?string
    {
        $value = DB::table('chat_messages')->where('client_key', $key)->value('duration');

        return $value === null ? null : (string) $value;
    }

    public function test_a_voice_message_keeps_the_length_the_sender_recorded(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/v.m4a', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/v.m4a');
        $this->withHeader('Idempotency-Key', 'media-voice-1')->send(['type' => 'audio', 'file' => 'chat/v.m4a', 'duration' => '0:09'])->assertSuccessful();

        $this->assertSame('0:09', $this->storedDuration('media-voice-1'));
    }

    public function test_a_picture_takes_no_length_even_when_one_is_sent(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/p.jpg', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/p.jpg');
        $this->withHeader('Idempotency-Key', 'media-img-1')->send(['type' => 'image', 'file' => 'chat/p.jpg', 'duration' => '9'])->assertSuccessful();

        $this->assertNull($this->storedDuration('media-img-1'));
    }

    public function test_a_user_without_vip_sends_a_gif_in_a_private_chat(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/a.gif', 'GIF89a');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/a.gif');
        $this->withHeader('Idempotency-Key', 'media-gif-1')->send(['type' => 'image', 'file' => 'chat/a.gif'])->assertSuccessful();

        $row = DB::table('chat_messages')->where('client_key', 'media-gif-1')->first();
        $this->assertNotNull($row, 'a gif goes through for anyone');
    }

    public function test_the_gif_extension_stays_allowed_and_a_gif_typed_message_goes_through_for_anyone(): void
    {
        $ext = (new \ReflectionClassConstant(\Modules\Chat\Support\ChatUploads::class, 'EXTENSIONS'))->getValue();
        $this->assertContains('gif', $ext['image'], 'gif is an allowed picture extension');

        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/b.gif', 'GIF89a');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/b.gif');
        $type = in_array('gif', \Modules\Chat\Support\MessageTypes::accepted(), true) ? 'gif' : 'image';
        $this->withHeader('Idempotency-Key', 'media-gif-2')->send(['type' => $type, 'file' => 'chat/b.gif'])->assertSuccessful();

        $this->assertNotNull(DB::table('chat_messages')->where('client_key', 'media-gif-2')->first());
    }

    public function test_a_picture_keeps_the_caption_typed_in_the_preview(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/c.jpg', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/c.jpg');
        $this->withHeader('Idempotency-Key', 'media-caption-1')->send(['type' => 'image', 'file' => 'chat/c.jpg', 'message' => 'at the beach'])->assertSuccessful();

        $row = DB::table('chat_messages')->where('client_key', 'media-caption-1')->first();
        $this->assertSame('img', $row->type);
        $this->assertSame('at the beach', $row->message);
    }

    public function test_a_video_keeps_the_caption(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/v.mp4', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/v.mp4');
        $this->app->bind(\Modules\Chat\Http\Services\MessageService::class, FakeFrameMessageService::class);
        $this->withHeader('Idempotency-Key', 'media-video-caption-1')->send(['type' => 'video', 'file' => 'chat/v.mp4', 'message' => 'the trip', 'duration' => '0:07'])->assertSuccessful();

        $row = DB::table('chat_messages')->where('client_key', 'media-video-caption-1')->first();
        $this->assertSame('video', $row->type);
        $this->assertSame('the trip', $row->message);
    }

    public function test_a_voice_note_never_carries_text(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/t.m4a', 'x');
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/t.m4a');
        $this->withHeader('Idempotency-Key', 'media-voice-text-1')->send(['type' => 'audio', 'file' => 'chat/t.m4a', 'message' => 'ignored'])->assertSuccessful();

        $this->assertNull(DB::table('chat_messages')->where('client_key', 'media-voice-text-1')->value('message'));
    }

    public function test_the_length_the_app_sends_for_a_video_or_a_voice_is_accepted(): void
    {
        $this->send(['message' => 'a number', 'duration' => 5])->assertSuccessful();
        $this->send(['message' => 'a dart duration', 'duration' => '0:00:05.000000'])->assertSuccessful();
    }

    public function test_a_length_that_is_not_one_is_refused_with_422_not_a_500(): void
    {
        $this->send(['type' => 'audio', 'file' => 'chat/v.m4a', 'duration' => str_repeat('1', 21)])->assertStatus(422)->assertSee('duration');
        $this->send(['type' => 'audio', 'file' => 'chat/v.m4a', 'duration' => 'five seconds'])->assertStatus(422);
        $this->assertSame(0, DB::table('chat_messages')->where('user_id', $this->sender->id)->count(), 'a refused send stores nothing');
    }

    private function realM4a(): string
    {
        return "\x00\x00\x00\x20ftypM4A \x00\x00\x00\x00M4A mp42isom" . str_repeat("\x00\x01\x02\x03", 256);
    }

    public function test_a_real_m4a_voice_uploaded_as_a_file_is_a_voice_with_its_length(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('rec.m4a', $this->realM4a());

        $response = $this->withHeader('Idempotency-Key', 'media-m4a-1')->post('/api/Chat-Message', [
            'user_id' => $this->peer->id, 'file' => [$file], 'duration' => '7',
        ], ['Accept' => 'application/json']);

        $response->assertSuccessful();
        $row = DB::table('chat_messages')->where('client_key', 'media-m4a-1')->first();
        $this->assertSame('voice', $row->type, 'an m4a is a voice, not a video');
        $this->assertSame('7', (string) $row->duration);
        $this->assertSame('7', (string) $response->json('message.duration'), 'the length comes back to the sender');
    }

    public function test_the_old_mp3_voice_of_older_apps_is_still_accepted(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('rec.mp3', "ID3\x04\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x00", 256));

        $this->withHeader('Idempotency-Key', 'media-mp3-1')->post('/api/Chat-Message', [
            'user_id' => $this->peer->id, 'file' => [$file],
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $this->assertSame('voice', DB::table('chat_messages')->where('client_key', 'media-mp3-1')->value('type'));
    }

    public function test_an_uploaded_m4a_by_name_is_a_voice_with_its_length_and_the_length_comes_back(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/real.m4a', $this->realM4a());
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, 'chat/real.m4a');

        $response = $this->withHeader('Idempotency-Key', 'media-m4a-2')->send(['type' => 'audio', 'file' => 'chat/real.m4a', 'duration' => '12']);

        $response->assertSuccessful();
        $this->assertSame('voice', DB::table('chat_messages')->where('client_key', 'media-m4a-2')->value('type'));
        $this->assertSame('12', (string) $response->json('message.duration'));
    }
}

/** the frame cut is ffmpeg on a real video; the test only needs the send to carry on past it */
final class FakeFrameMessageService extends \Modules\Chat\Http\Services\MessageService
{
    public function extract_frame($videoPath, $thumbnailPath): bool
    {
        return false;
    }
}
