<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Http\Services\MessageService;
use Modules\Chat\Support\ChatMediaLimits;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatMediaSettingsAreEnforcedTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        foreach ([ChatMediaLimits::TYPES_KEY, ChatMediaLimits::FILE_MB_KEY, ChatMediaLimits::VIDEO_MB_KEY] as $key) {
            DB::table('settings')->where('key', $key)->delete();
        }
    }

    private function send(UploadedFile $file): int
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $room = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $a->id, 'type' => 'message']);
        $request = Request::create('/x', 'POST', [], [], ['file' => $file]);

        app(MessageService::class)->handleFileUpload($request, $room, $message, $a);

        return MessageAlbum::where('chat_message_id', $message->id)->count();
    }

    public function test_with_the_defaults_a_picture_is_stored(): void
    {
        $this->assertSame(1, $this->send(UploadedFile::fake()->image('a.png', 40, 40)));
    }

    public function test_a_kind_switched_off_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'video,pdf');

        $this->assertSame(0, $this->send(UploadedFile::fake()->image('a.png', 40, 40)));
    }

    public function test_a_file_over_the_largest_size_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');

        $this->assertSame(0, $this->send(UploadedFile::fake()->image('big.png', 40, 40)->size(2048)));
        $this->assertSame(1, $this->send(UploadedFile::fake()->image('small.png', 40, 40)->size(100)));
    }

    private function sendByName(array $input, ?string $storedAs = null, int $kb = 0): int
    {
        if ($storedAs !== null) {
            Storage::disk('public')->put($storedAs, str_repeat('a', $kb * 1024));
        }
        [$a, $b] = User::factory()->count(2)->create()->all();
        if ($storedAs !== null) {
            // a name is only accepted when the sender uploaded it through the chat (the upload ownership rule)
            \Modules\Chat\Support\ChatUploads::record($a->id, $storedAs);
        }
        $room = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $a->id, 'type' => 'message']);

        app(MessageService::class)->handleFileUpload(Request::create('/x', 'POST', $input), $room, $message, $a);

        return MessageAlbum::where('chat_message_id', $message->id)->count();
    }

    public function test_a_stored_picture_by_name_is_stored_within_the_limits(): void
    {
        $this->assertSame(1, $this->sendByName(['file' => 'chat/a.png', 'type' => 'image'], 'chat/a.png', 10));
    }

    public function test_a_stored_picture_by_name_over_the_file_size_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');

        $this->assertSame(0, $this->sendByName(['file' => 'chat/big.png', 'type' => 'image'], 'chat/big.png', 2048));
    }

    public function test_a_stored_file_by_name_that_cannot_be_read_is_not_stored(): void
    {
        $this->assertSame(0, $this->sendByName(['file' => 'chat/missing.png', 'type' => 'image']));
    }

    public function test_a_stored_picture_by_name_of_a_kind_switched_off_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'video,pdf');

        $this->assertSame(0, $this->sendByName(['file' => 'chat/a.png', 'type' => 'image'], 'chat/a.png', 10));
    }

    public function test_a_stored_video_by_name_of_a_kind_switched_off_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'image,pdf');

        $this->assertSame(0, $this->sendByName(['file' => 'chat/v.mp4', 'type' => 'video'], 'chat/v.mp4', 10));
    }

    public function test_a_stored_video_by_name_over_the_video_size_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::VIDEO_MB_KEY, '1');

        $this->assertSame(0, $this->sendByName(['file' => 'chat/v.mp4', 'type' => 'video'], 'chat/v.mp4', 2048));
    }

    public function test_video_name_with_video_switched_off_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'image,pdf');

        $this->assertSame(0, $this->sendByName(['video_name' => 'chat/v.mp4'], 'chat/v.mp4', 10));
    }

    public function test_video_name_over_the_video_size_is_not_stored(): void
    {
        (new SettingsService())->set(ChatMediaLimits::VIDEO_MB_KEY, '1');

        $this->assertSame(0, $this->sendByName(['video_name' => 'chat/v.mp4'], 'chat/v.mp4', 2048));
    }

    public function test_a_stored_picture_named_by_its_url_is_read_by_the_stored_size(): void
    {
        $url = rtrim((string) config('app.url'), '/') . Storage::disk('public')->url('chat/u.png');
        $this->assertSame(1, $this->sendByName(['file' => $url, 'type' => 'image'], 'chat/u.png', 10));

        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');
        $big = rtrim((string) config('app.url'), '/') . Storage::disk('public')->url('chat/big-u.png');
        $this->assertSame(0, $this->sendByName(['file' => $big, 'type' => 'image'], 'chat/big-u.png', 2048));
    }
}
