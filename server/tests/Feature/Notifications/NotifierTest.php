<?php

namespace Tests\Feature\Notifications;

use App\Contracts\PushProvider;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The notification system of the base: the catalogue is a table, one service reads it, the push goes through the
 * provider the panel selected.
 */
class NotifierTest extends TestCase
{
    use DatabaseTransactions;

    private RecordingPush $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        // plantBase keeps a row that exists (an admin's edit): a database planted by an older catalogue would answer its old text
        \App\Models\NotificationTemplate::query()->whereNull('feature_slug')->delete();
        NotificationTemplates::plantBase();

        $this->push = new RecordingPush();
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'recording');
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function user(string $lang = 'en', string $token = 'tok-1', int $loggedOut = 0): User
    {
        return User::factory()->create(['lan' => $lang, 'notification_id' => $token, 'is_logout' => $loggedOut, 'name' => 'Sama']);
    }

    public function test_a_send_fills_the_variables_in_the_users_language(): void
    {
        $en = $this->user('en', 'tok-en');
        $ar = $this->user('ar', 'tok-ar');

        Notifier::send('account_banned', $en, ['hours' => 5]);
        Notifier::send('account_banned', $ar, ['hours' => 5]);

        $this->assertSame(2, count($this->push->sent));
        $this->assertSame('Your account is banned', $this->push->sent[0]['title']);
        $this->assertStringContainsString('5 hours', $this->push->sent[0]['body']);
        $this->assertSame('تم حظر حسابك', $this->push->sent[1]['title']);
        $this->assertStringContainsString('5 ساعة', $this->push->sent[1]['body']);
        $this->assertSame('ban-user', $this->push->sent[0]['options']['messageType']);
    }

    public function test_a_call_can_replace_the_templates_message_type_for_that_send_only(): void
    {
        $to = $this->user('en', 'tok-mt');

        Notifier::send('account_banned', $to, ['hours' => 5], ['messageType' => 'chat-private']);
        Notifier::send('account_banned', $to, ['hours' => 5]);

        $this->assertSame('chat-private', $this->push->sent[0]['options']['messageType']);
        $this->assertSame('ban-user', $this->push->sent[1]['options']['messageType']);
    }

    public function test_the_sender_given_in_the_call_reaches_the_push_provider(): void
    {
        $to = $this->user('en', 'tok-sender');
        $sender = User::factory()->create(['name' => 'Sender']);

        Notifier::send('account_banned', $to, ['hours' => 5], ['user' => $sender]);
        Notifier::send('account_banned', $to, ['hours' => 5]);

        $this->assertSame($sender->id, $this->push->sent[0]['options']['user']->id);
        $this->assertArrayNotHasKey('user', $this->push->sent[1]['options']);
    }

}

final class RecordingPush implements PushProvider
{
    /** @var list<array{tokens:array,title:string,body:string,data:array,options:array}> */
    public array $sent = [];

    public function key(): string
    {
        return 'recording';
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
        $this->sent[] = compact('tokens', 'title', 'body', 'data', 'options');

        return null;
    }

}
