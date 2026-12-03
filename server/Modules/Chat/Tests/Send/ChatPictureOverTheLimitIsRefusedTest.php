<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Support\ChatMediaLimits;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/**
 * The service itself (the door every sender goes through: direct chat, group, channel) must not drop a picture that is over the size limit
 * without a word: it refuses with the size, so the sender gets a 422 naming the limit. A picture of a type the server does not take is
 * still skipped, as before.
 */
final class ChatPictureOverTheLimitIsRefusedTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');
    }

    private function upload(UploadedFile $file): void
    {
        $request = Request::create('/x', 'POST', [], [], ['file' => $file]);
        $request->setUserResolver(fn () => new User());

        app(MessageService::class)->handleFileUpload($request, (object) ['id' => 1], new ChatMessage(), new User());
    }

    public function test_a_picture_over_the_limit_is_refused_naming_the_size(): void
    {
        try {
            $this->upload(UploadedFile::fake()->image('big.png', 20, 20)->size(2048));
            $this->fail('a picture over the limit must be refused, not skipped');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1MB', $e->errors()['file'][0]);
        }
    }

    public function test_a_picture_inside_the_limit_is_not_refused_for_its_size(): void
    {
        try {
            $this->upload(UploadedFile::fake()->image('ok.png', 20, 20)->size(100));
        } catch (ValidationException $e) {
            $this->fail('a small picture was refused: ' . $e->getMessage());
        } catch (\Throwable) {
            // past the size check it needs a saved message; the size is not what stopped it
        }
        $this->assertTrue(true);
    }

    public function test_an_album_with_a_picture_over_the_limit_leaves_no_file_of_its_good_pictures_behind(): void
    {
        $sender = User::factory()->create();
        $peer = User::factory()->create();
        $chat = \Modules\Chat\Http\Services\ChatRoomService::class;
        $chatRoom = app($chat)->getOrCreateChatRoom($sender, $peer->id);
        $message = app(\Modules\Chat\Http\Services\ChatService::class)->createChatMessage(['chat_room_id' => $chatRoom->id, 'user_id' => $sender->id, 'message' => 'album']);
        $room = (object) ['id' => (int) $chatRoom->id];

        $request = Request::create('/x', 'POST', [], [], ['file' => [
            UploadedFile::fake()->image('a.png', 20, 20)->size(100),
            UploadedFile::fake()->image('b.png', 20, 20)->size(100),
            UploadedFile::fake()->image('big.png', 20, 20)->size(2048),
        ]]);
        try {
            app(MessageService::class)->handleFileUpload($request, $room, $message, $sender);
            $this->fail('the album with a picture over the limit must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1MB', $e->errors()['file'][0]);
        }

        $this->assertSame([], Storage::disk('public')->allFiles(\Modules\Chat\Entities\ChatRoom::mediaDir($room->id)), 'the good pictures stored before the big one are removed');
        $this->assertSame(0, \Modules\Chat\Entities\MessageAlbum::where('chat_message_id', $message->id)->count());
    }
}
