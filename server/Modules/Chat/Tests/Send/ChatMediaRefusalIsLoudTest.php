<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\ChatMediaLimits;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatMediaRefusalIsLoudTest extends TestCase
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
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        foreach ([ChatMediaLimits::TYPES_KEY, ChatMediaLimits::FILE_MB_KEY, ChatMediaLimits::VIDEO_MB_KEY] as $key) {
            DB::table('settings')->where('key', $key)->delete();
        }
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    private function send(array $body)
    {
        return $this->postJson('/api/Chat-Message', ['user_id' => $this->peer->id] + $body);
    }

    private function messages(): int
    {
        return DB::table('chat_messages')->where('user_id', $this->sender->id)->count();
    }

    private function stored(string $name, int $kb): void
    {
        Storage::disk('public')->put($name, str_repeat('a', $kb * 1024));
        \Modules\Chat\Support\ChatUploads::record($this->sender->id, $name);
    }

    private function assertRefused($response, string $text): void
    {
        $response->assertStatus(422);
        $this->assertStringContainsString($text, (string) $response->json('message'), 'the answer says why, in words');
        $this->assertSame(0, $this->messages(), 'nothing is stored, not even an empty message');
    }

    public function test_a_stored_video_of_a_kind_switched_off_is_refused_with_a_sentence(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'image,pdf');
        $this->stored('chat/v.mp4', 10);

        $this->assertRefused($this->send(['message' => 'look', 'type' => 'video', 'file' => 'chat/v.mp4']), 'switched off');
        $this->assertRefused($this->send(['video_name' => 'chat/v.mp4']), 'switched off');
    }

    public function test_a_stored_file_over_the_size_is_refused_naming_the_size(): void
    {
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');
        $this->stored('chat/big.jpg', 2048);

        $this->assertRefused($this->send(['type' => 'image', 'file' => 'chat/big.jpg']), '1 MB');
    }

    public function test_a_stored_file_that_cannot_be_read_is_refused(): void
    {
        $this->assertRefused($this->send(['type' => 'image', 'file' => 'chat/missing.jpg']), 'could not be read');
    }

    public function test_a_direct_upload_of_a_kind_switched_off_or_too_big_is_refused(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'video,pdf');
        $this->assertRefused($this->send(['file' => [UploadedFile::fake()->image('a.png', 20, 20)]]), 'switched off');

        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'image,video');
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '1');
        $this->assertRefused($this->send(['file' => [UploadedFile::fake()->image('big.png', 20, 20)->size(2048)]]), '1 MB');
    }

    public function test_the_refusal_comes_in_the_users_language(): void
    {
        (new SettingsService())->set(ChatMediaLimits::TYPES_KEY, 'image');
        $this->stored('chat/v.mp4', 10);

        $this->withHeader('X-localization', 'ar');
        $this->assertRefused($this->send(['type' => 'video', 'file' => 'chat/v.mp4']), 'موقوف');
    }

    public function test_a_stored_picture_within_the_limits_is_still_sent(): void
    {
        $this->stored('chat/ok.jpg', 10);

        $this->send(['type' => 'image', 'file' => 'chat/ok.jpg'])->assertSuccessful();
        $this->assertSame(1, $this->messages());
    }
}
