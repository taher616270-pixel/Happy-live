<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Contracts\PushProvider;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Chat\Jobs\SendChatNotification;
use Tests\TestCase;

final class ChatMessagePushIsNotInInboxTest extends TestCase
{
    use DatabaseTransactions;

    private ChatRecordingPush $push;

    /** @var array<string,mixed> the user parts as they were, put back after a test that replaced the avatar part */
    private array $userParts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->userParts = (new \ReflectionClass(\App\Support\UserPayload::class))->getStaticPropertyValue('parts');
        NotificationTemplates::plantBase();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Chat/feature.json')), true);
        [$defs] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'chat');
        NotificationTemplates::plant($defs, 'chat');
        $this->push = new ChatRecordingPush();
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'chat-recording');
    }

    protected function tearDown(): void
    {
        (new \ReflectionClass(\App\Support\UserPayload::class))->setStaticPropertyValue('parts', $this->userParts);
        parent::tearDown();
    }

    /** The avatar part is the profile's when the profile is on: this test puts its own in that place, whoever holds it. */
    private function replaceAvatarPart(?string $avatar): void
    {
        $class = new \ReflectionClass(\App\Support\UserPayload::class);
        $parts = $class->getStaticPropertyValue('parts');
        $parts['avatar'] = ['owner' => 'chat-test', 'fn' => fn () => $avatar, 'preload' => null];
        $class->setStaticPropertyValue('parts', $parts);
    }

    private function user(): User
    {
        return User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0, 'name' => 'Mona']);
    }

    public function test_a_chat_message_reaches_the_phone_and_writes_no_inbox_row(): void
    {
        $to = $this->user();

        (new SendChatNotification('chat.message', [$to->id], ['sender' => 'Sama', 'message' => 'hello'], ['data' => ['chat_room_id' => '5', 'tag' => 'chat_user_9']]))->handle();

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $to->id)->count(), 'the bell list stays empty');
        $this->assertCount(1, $this->push->sent, 'the phone still gets the alert');
        $this->assertSame('hello', $this->push->sent[0]['body']);
        $this->assertSame('chat_user_9', $this->push->sent[0]['data']['tag'], 'the conversation id rides along so the phone can clear it when the chat is opened');
        $this->assertArrayNotHasKey('official_message_id', $this->push->sent[0]['data'], 'there is no inbox row for the push to open');
    }
    private function queuedAlertFor(?string $avatar): SendChatNotification
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->replaceAvatarPart($avatar);
        config(['filesystems.disks.public.url' => 'https://cdn.example.com/storage', 'filesystems.disks.' . config('filesystems.default') . '.url' => 'https://cdn.example.com/storage']);
        $from = $this->user();
        $to = $this->user();
        $message = new \Modules\Chat\Entities\ChatMessage(['chat_room_id' => 5, 'message' => 'hello', 'type' => 'text']);
        $message->user_id = $from->id;
        $message->setRelation('user', $from);

        app(\Modules\Chat\Http\Services\MessageService::class)->sendNotification($to, $message);

        return \Illuminate\Support\Facades\Queue::pushed(SendChatNotification::class)->first();
    }

    public function test_the_picture_part_works_when_the_profile_already_holds_the_avatar_part(): void
    {
        \App\Support\UserPayload::register('avatar', 'profile', fn () => 'avatars/profile-owned.png');

        $this->assertSame('https://cdn.example.com/storage/avatars/sama.png', $this->queuedAlertFor('avatars/sama.png')->opts['data']['image']);
    }

    public function test_the_alert_of_a_private_message_carries_the_senders_picture_as_a_full_address(): void
    {
        $this->assertSame('https://cdn.example.com/storage/avatars/sama.png', $this->queuedAlertFor('avatars/sama.png')->opts['data']['image']);
    }

    public function test_the_alert_of_a_private_message_has_no_picture_when_the_sender_has_none(): void
    {
        $this->assertArrayNotHasKey('image', $this->queuedAlertFor(null)->opts['data']);
    }
}

final class ChatRecordingPush implements PushProvider
{
    public array $sent = [];

    public function key(): string
    {
        return 'chat-recording';
    }

    public function label(): string
    {
        return 'Recording';
    }

    public function configured(): bool
    {
        return true;
    }

    public function settingsView(): ?string
    {
        return null;
    }

    public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
    {
        $this->sent[] = ['tokens' => $tokens, 'title' => $title, 'body' => $body, 'data' => $data];

        return null;
    }
}
