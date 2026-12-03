<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Contracts\PushProvider;
use App\Models\User;
use App\Services\Notifications\FirebaseNotificationService;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `data.tag` of a push is the key the phone replaces or clears notifications by (a chat's notifications leave the bar when the
 * chat is opened): FCM carries it as android.notification.tag, and iOS groups by apns aps.thread-id.
 */
final class PushTagTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-tag']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
    }

    public function test_the_tag_is_the_android_tag_and_the_ios_thread(): void
    {
        $payload = FirebaseNotificationService::withTag(['token' => 't'], ['tag' => 'chat_user_7']);

        $this->assertSame('chat_user_7', $payload['android']['notification']['tag']);
        $this->assertSame('chat_user_7', $payload['apns']['payload']['aps']['thread-id']);
    }

    public function test_no_tag_or_a_bad_one_adds_nothing(): void
    {
        foreach ([[], ['tag' => ''], ['tag' => null], ['tag' => ['a']], ['tag' => str_repeat('x', 201)]] as $data) {
            $this->assertSame(['token' => 't'], FirebaseNotificationService::withTag(['token' => 't'], $data));
        }
    }

    public function test_the_single_device_push_sends_the_tag_to_fcm(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'm'], 200)]);

        FirebaseNotificationService::send_firebase_notification(['tok-aaaaaaaaaaaa'], 'T', 'B', '', ['tag' => 'chat_user_9', 'image' => null]);
        FirebaseNotificationService::send_firebase_notification(['tok-bbbbbbbbbbbb'], 'T', 'B', '', ['x' => '1']);

        $bodies = [];
        Http::assertSent(function (Request $request) use (&$bodies) {
            $bodies[] = $request->data()['message'] ?? [];

            return true;
        });
        $this->assertCount(2, $bodies);
        $this->assertSame('chat_user_9', $bodies[0]['android']['notification']['tag']);
        $this->assertSame('chat_user_9', $bodies[0]['apns']['payload']['aps']['thread-id']);
        $this->assertArrayNotHasKey('tag', $bodies[1]['android']['notification'] ?? []);
        $this->assertArrayNotHasKey('apns', $bodies[1]);
    }

    public function test_the_queued_multi_device_job_applies_the_tag_too(): void
    {
        $src = (string) file_get_contents(base_path('app/Jobs/SendFirebaseNotificationJob.php'));

        $this->assertStringContainsString('FirebaseNotificationService::withTag($payload, $this->data)', $src);
    }

    public function test_the_notifier_hands_the_tag_to_the_push_provider(): void
    {
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        $push = new TagRecordingPush();
        app(PushProviders::class)->register($push);
        (new SettingsService())->set(PushProviders::SETTING, 'tagrec');
        $to = User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-tag-1', 'is_logout' => 0]);

        Notifier::send('account_banned', $to, ['hours' => 5], ['data' => ['tag' => 'chat_user_3']]);

        $this->assertSame('chat_user_3', $push->sent[0]['data']['tag'] ?? null);
        NotificationTypes::flush();
    }
}

final class TagRecordingPush implements PushProvider
{
    /** @var list<array{data:array}> */
    public array $sent = [];

    public function key(): string
    {
        return 'tagrec';
    }

    public function label(): string
    {
        return 'Tag recording';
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
        $this->sent[] = ['data' => $data];

        return null;
    }
}
