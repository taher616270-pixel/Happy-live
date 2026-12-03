<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Contracts\PushProvider;
use App\Jobs\SendNotificationEmail;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Notify;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * A user has two notification channels, in_app (the inbox and the phone alert that rides on it) and email. Email is queued only when the server
 * has a mail server, the account has a confirmed address, the user did not switch the type's email off and the template has the email channel.
 */
class NotificationChannelsTest extends TestCase
{
    use \Tests\Concerns\PlantsASupportTypeEvent;

    use DatabaseTransactions;

    private ChannelsRecordingPush $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        $this->plantSupportEvents();
        Queue::fake();

        $this->push = new ChannelsRecordingPush();
        app(PushProviders::class)->register($this->push);
        $settings = new SettingsService();
        $settings->set(PushProviders::SETTING, 'channels-recording');
        $this->mailServer(true);
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function mailServer(bool $on): void
    {
        $values = ['mail_driver' => 'smtp', 'smtp_host' => $on ? 'mail.example.test' : '', 'mail_from_address' => $on ? 'noreply@example.test' : ''];
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                \App\Models\Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        });
        config(['mail.mailers.smtp.host' => $on ? 'mail.example.test' : '', 'mail.from.address' => $on ? 'noreply@example.test' : '']);
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + [
            'lan' => 'en', 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0, 'name' => 'Sama',
            'email' => 'sama' . uniqid() . '@example.test', 'email_verified_at' => now(),
        ]);
    }

    private function lock(User $u, string $type, string $channel): void
    {
        UserNotificationPref::query()->create(['user_id' => $u->id, 'type_key' => $type, 'channel' => $channel, 'enabled' => false]);
    }

    private function emailed(): array
    {
        return array_map(fn ($job) => (string) User::query()->whereKey($job->userId)->value('email'), Queue::pushed(SendNotificationEmail::class)->all());
    }

    private function inboxCount(User $u): int
    {
        return OfficialMessage::query()->where('user_id', $u->id)->count();
    }

    // (a) a type locked on email only: the inbox row and the push arrive, the email does not

    public function test_a_type_switched_off_on_email_only_still_reaches_the_inbox_and_the_phone(): void
    {
        $locked = $this->user();
        $open = $this->user();
        $this->lock($locked, 'support', 'email');

        Notifier::send('ticket_closed', [$locked->id, $open->id]);

        $this->assertSame(1, $this->inboxCount($locked));
        $this->assertSame(1, $this->inboxCount($open));
        $this->assertSame([$open->email], $this->emailed(), 'only the user who kept email on is mailed');
        $this->assertGreaterThanOrEqual(1, count($this->push->sent));
        $this->assertContains($locked->notification_id, $this->push->sent[0]['tokens']);
    }

    public function test_a_type_switched_off_in_app_sends_no_inbox_row_and_no_push_but_the_email_still_goes(): void
    {
        $u = $this->user();
        $this->lock($u, 'support', 'in_app');

        Notifier::send('ticket_closed', $u);

        $this->assertSame(0, $this->inboxCount($u));
        $this->assertSame([], $this->push->sent);
        $this->assertSame([$u->email], $this->emailed());
    }

    // (b) no address, no mail server, an address nobody confirmed: no email is queued

    public function test_no_email_is_queued_without_an_address_a_confirmed_one_or_a_mail_server(): void
    {
        $noAddress = $this->user(['email' => null, 'email_verified_at' => null]);
        $unconfirmed = $this->user(['email_verified_at' => null]);

        Notifier::send('ticket_closed', [$noAddress->id, $unconfirmed->id]);
        $this->assertSame([], $this->emailed());
        $this->assertSame(1, $this->inboxCount($noAddress), 'the inbox does not depend on the address');

        $this->mailServer(false);
        $withAddress = $this->user();
        Notifier::send('ticket_closed', $withAddress);
        $this->assertSame([], $this->emailed(), 'a server with no mail server queues nothing');
        $this->assertSame(1, $this->inboxCount($withAddress));
    }

    public function test_the_settings_say_whether_email_can_reach_this_account(): void
    {
        $noAddress = $this->user(['email' => null, 'email_verified_at' => null]);
        Sanctum::actingAs($noAddress);
        $body = $this->getJson('/api/notifications/settings')->assertOk()->json('data');
        $this->assertTrue($body['email_configured']);
        $this->assertNull($body['email']);
        $this->assertFalse($body['email_available']);

        $this->mailServer(false);
        $withAddress = $this->user(['email' => 'abdelrahman@gmail.test']);
        Sanctum::actingAs($withAddress);
        $body = $this->getJson('/api/notifications/settings')->assertOk()->json('data');
        $this->assertFalse($body['email_configured']);
        $this->assertSame('a***@gmail.test', $body['email']);
        $this->assertFalse($body['email_available']);

        $this->mailServer(true);
        $body = $this->getJson('/api/notifications/settings')->assertOk()->json('data');
        $this->assertTrue($body['email_available']);
    }

    public function test_the_settings_shape_is_the_contract(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);

        $res = $this->getJson('/api/notifications/settings')->assertOk();
        $this->assertTrue($res->json('success'));
        $groups = $res->json('data.groups');
        $this->assertSame('base', $groups[0]['key']);
        $types = collect($groups[0]['types'])->keyBy('key');
        $this->assertSame(['system', 'support'], $types->keys()->all(), 'the base lists only what it sends; announcement belongs to the feature that sends it');
        foreach ($types as $type) {
            $this->assertSame(['key', 'label', 'description', 'mandatory', 'in_app', 'email'], array_keys($type));
            $this->assertNotSame('', $type['description']);
            $this->assertStringNotContainsString('notification_types.', $type['label'] . $type['description']);
        }
        $this->assertSame('Account & security alerts', $types['system']['label']);
        $this->assertTrue($types['system']['mandatory']);
        $this->assertFalse($types['support']['mandatory']);
        $this->assertTrue($types['support']['in_app'] && $types['support']['email'], 'both channels are on by default');
    }

    // (c) mandatory

    public function test_a_mandatory_type_refuses_in_app_off_with_422_and_allows_email_off(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);

        $res = $this->putJson('/api/notifications/settings', ['type' => 'system', 'channel' => 'in_app', 'enabled' => false])->assertStatus(422);
        $this->assertFalse($res->json('success'));
        $this->assertNotSame('', $res->json('message'));
        $this->assertSame(0, UserNotificationPref::query()->where('user_id', $u->id)->count());

        $res = $this->putJson('/api/notifications/settings', ['type' => 'system', 'channel' => 'email', 'enabled' => false])->assertOk();
        $system = collect($res->json('data.groups.0.types'))->firstWhere('key', 'system');
        $this->assertTrue($system['in_app']);
        $this->assertFalse($system['email']);

        Notifier::send('password_changed', $u);
        $this->assertSame(1, $this->inboxCount($u), 'a mandatory notice still arrives in the app');
        $this->assertSame([], $this->emailed(), 'and the email the user closed is not sent');
    }

    public function test_an_unknown_channel_is_refused_and_push_is_not_a_channel(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);

        foreach (['push', 'sms', 'dialog', 'panel'] as $channel) {
            $this->putJson('/api/notifications/settings', ['type' => 'support', 'channel' => $channel, 'enabled' => false])->assertStatus(422);
        }
        $this->assertSame(0, UserNotificationPref::query()->where('user_id', $u->id)->count());
    }

    public function test_a_put_stores_one_channel_and_answers_with_the_new_state(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);

        $res = $this->putJson('/api/notifications/settings', ['type' => 'support', 'channel' => 'email', 'enabled' => false])->assertOk();
        $support = collect($res->json('data.groups.0.types'))->firstWhere('key', 'support');
        $this->assertTrue($support['in_app']);
        $this->assertFalse($support['email']);

        $res = $this->putJson('/api/notifications/settings', ['type' => 'support', 'channel' => 'email', 'enabled' => true])->assertOk();
        $this->assertTrue(collect($res->json('data.groups.0.types'))->firstWhere('key', 'support')['email']);
        $this->assertSame(0, UserNotificationPref::query()->where('user_id', $u->id)->count(), 'on is the absence of a row');

        $this->putJson('/api/notifications/settings', ['type' => 'no_such_type', 'channel' => 'email', 'enabled' => false])->assertOk();
        $this->assertSame(0, UserNotificationPref::query()->where('user_id', $u->id)->count(), 'an unknown type writes nothing');
    }

    public function test_an_old_in_app_lock_of_a_mandatory_type_is_ignored_when_sending(): void
    {
        $u = $this->user();
        $this->lock($u, 'system', 'in_app');

        Notifier::send('password_changed', $u);

        $this->assertSame(1, $this->inboxCount($u));
    }

    public function test_the_mandatory_type_protects_in_app_even_when_the_event_itself_is_not_mandatory(): void
    {
        $u = $this->user();
        $this->lock($u, 'system', 'in_app');
        NotificationTemplate::query()->where('key', 'password_changed')->update(['mandatory' => false]);

        Notifier::send('password_changed', $u);

        $this->assertSame(1, $this->inboxCount($u));
    }

    public function test_a_feature_push_still_reaches_a_user_whose_lock_row_is_on_a_mandatory_type(): void
    {
        $u = $this->user();
        $this->lock($u, 'system', 'in_app');

        $result = Notify::feature('base', 'system')->to([$u->id])->send(['title' => 't', 'body' => 'b']);

        $this->assertSame(['sent' => 1, 'filtered' => 0], $result, 'a mandatory type is never filtered, whatever row is stored');
    }

    public function test_a_feature_push_skips_a_user_who_switched_a_normal_type_off(): void
    {
        $u = $this->user();
        $this->lock($u, 'support', 'in_app');

        $result = Notify::feature('base', 'support')->to([$u->id])->send(['title' => 't', 'body' => 'b']);

        $this->assertSame(['sent' => 0, 'filtered' => 1], $result);
    }

    public function test_the_email_preference_is_not_read_when_the_server_has_no_mail_server(): void
    {
        $this->mailServer(false);
        $u = $this->user();
        \Illuminate\Support\Facades\DB::enableQueryLog();

        Notifier::send('ticket_closed', $u);

        $emailReads = array_filter(\Illuminate\Support\Facades\DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'user_notification_prefs') && in_array('email', $q['bindings'], true));
        $this->assertSame([], array_values($emailReads), 'no mail server: nothing to decide, so no preference query');
        $this->assertSame(1, $this->inboxCount($u));
    }

    public function test_the_inbox_list_keeps_the_rows_of_a_mandatory_type_whatever_a_lock_row_says(): void
    {
        $this->plantFeatureEvent(false);
        $u = $this->user();
        $this->lock($u, 'system', 'in_app');
        $this->lock($u, 'support', 'in_app');
        $this->lock($u, 'chan_qa.news', 'email');
        foreach (['system' => 'SYS', 'support' => 'SUP', 'chan_qa.news' => 'ANN'] as $type => $title) {
            \App\Helpers\Common::sendOfficialMessage($u->id, 'body', $title, 1, null, null, null, null, $type);
        }

        $titles = NotificationTypes::hideLockedFrom(OfficialMessage::query()->where('user_id', $u->id), $u->id)->pluck('title')->all();

        sort($titles);
        $this->assertSame(['ANN', 'SYS'], $titles, 'support is hidden (its in_app is off); system stays (mandatory); an email lock hides nothing');
    }

    // email is for in_app-class events only

    public function test_a_dialog_and_a_panel_event_never_send_an_email(): void
    {
        $u = $this->user();

        Notifier::send('session_replaced', $u, ['device' => 'x']);
        Notifier::send('app_update_required', $u);
        Notifier::send('admin_ticket_new', 'admins', ['name' => 'n', 'excerpt' => 'e']);

        $this->assertSame([], $this->emailed());
        $this->assertSame(['dialog'], NotificationTemplate::query()->where('key', 'session_replaced')->first()->channelList());
    }

    public function test_the_template_with_email_switched_off_sends_no_email(): void
    {
        $u = $this->user();
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->first();
        $this->assertSame(['in_app', 'email'], $row->channelList());
        $row->update(['channels' => 'in_app']);

        Notifier::send('ticket_closed', $u);

        $this->assertSame([], $this->emailed());
        $this->assertSame(1, $this->inboxCount($u));
    }

    public function test_the_email_carries_the_title_the_text_and_the_app_name_and_no_link(): void
    {
        $u = $this->user();

        Notifier::send('ticket_closed', $u);

        $jobs = Queue::pushed(SendNotificationEmail::class);
        $this->assertCount(1, $jobs);
        $job = $jobs->first();
        $this->assertSame('Request closed', $job->title);
        $this->assertStringContainsString('support request was closed', $job->text);
        $mail = new \App\Mail\NotificationMail($job->title, $job->text . ' <a href="https://evil.test">x</a>', $job->appName);
        $html = $mail->render();
        $this->assertStringNotContainsString('<a ', $html, 'what a text carries is escaped, never a live link');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString($job->appName, $html);
    }

    // flooding: a cap per recipient and type per hour, the rest stays in the inbox; the job re-reads the account; a down queue never blocks the inbox row

    public function test_sixty_calls_queue_no_more_than_the_hourly_cap_and_every_one_still_reaches_the_inbox(): void
    {
        $u = $this->user();

        for ($i = 0; $i < 60; $i++) {
            Notifier::send('ticket_closed', $u);
        }

        $this->assertSame(Notifier::EMAIL_PER_HOUR, Queue::pushed(SendNotificationEmail::class)->count());
        $this->assertSame(60, $this->inboxCount($u));
    }

    public function test_the_cap_is_per_type_and_per_recipient(): void
    {
        $a = $this->user();
        $b = $this->user();
        for ($i = 0; $i < 20; $i++) {
            Notifier::send('ticket_closed', $a);
        }

        Notifier::send('password_changed', $a);
        Notifier::send('ticket_closed', $b);

        $this->assertSame(Notifier::EMAIL_PER_HOUR + 2, Queue::pushed(SendNotificationEmail::class)->count(), 'another type and another recipient are not capped by it');
    }

    private function runJob(SendNotificationEmail $job): array
    {
        $sent = [];
        $mailer = Mockery::mock(RuntimeMailer::class)->makePartial();
        $mailer->shouldReceive('configured')->andReturn(true);
        $mailer->shouldReceive('send')->andReturnUsing(function ($to) use (&$sent) {
            $sent[] = $to;
        });
        $job->handle($mailer);

        return $sent;
    }

    public function test_the_job_reads_the_account_when_it_runs_not_the_address_it_was_queued_with(): void
    {
        $u = $this->user(['email' => 'old@example.test']);
        $job = new SendNotificationEmail($u->id, 'support', 'T', 'B', 'App');
        $this->assertSame(['old@example.test'], $this->runJob($job));

        User::query()->whereKey($u->id)->update(['email' => 'new@example.test']);
        $this->assertSame(['new@example.test'], $this->runJob($job), 'a changed address is the one mailed');

        User::query()->whereKey($u->id)->update(['email_verified_at' => null]);
        $this->assertSame([], $this->runJob($job), 'an address nobody confirmed is not written to');
    }

    public function test_the_job_sends_nothing_when_the_user_switched_the_type_off_since_or_is_gone(): void
    {
        $u = $this->user();
        $job = new SendNotificationEmail($u->id, 'support', 'T', 'B', 'App');
        $this->lock($u, 'support', 'email');
        $this->assertSame([], $this->runJob($job));

        $gone = new SendNotificationEmail(99999999, 'support', 'T', 'B', 'App');
        $this->assertSame([], $this->runJob($gone));
    }

    public function test_the_job_has_a_global_rate_limit_middleware(): void
    {
        $middleware = (new SendNotificationEmail(1, 'support', 'T', 'B', 'App'))->middleware();

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(RateLimited::class, $middleware[0]);
    }

    public function test_a_queue_that_is_down_does_not_stop_the_inbox_row(): void
    {
        $u = $this->user();
        $bus = Mockery::mock(Dispatcher::class)->shouldIgnoreMissing();
        $bus->shouldReceive('dispatch')->with(Mockery::type(SendNotificationEmail::class))->andThrow(new RuntimeException('queue down'));
        $this->app->instance(Dispatcher::class, $bus);

        $result = Notifier::send('ticket_closed', $u);

        $this->assertSame(1, $this->inboxCount($u));
        $this->assertSame(0, $result['email']);
    }

    // the email default: on for system and support only; a new feature type is off until the user turns it on

    private function plantFeatureEvent(bool $defaultEmail): void
    {
        NotificationTemplates::plant(['chan_qa.news' => [
            'audience' => 'user', 'channels' => ['in_app'], 'variables' => [], 'enabled' => true, 'mandatory' => false, 'editable' => true,
            'type' => 'chan_qa.news', 'message_type' => null, 'email_default' => $defaultEmail, 'texts' => ['en' => ['title' => 'T', 'body' => 'B']],
        ]], 'chan_qa');
        NotificationTypes::flush();
        NotificationTypes::register('support', 'notification_types.support', NotificationTypes::BASE_GROUP, true, true);
    }

    public function test_a_new_feature_type_sends_no_email_until_the_user_turns_it_on_but_system_does(): void
    {
        $this->plantFeatureEvent(false);
        $u = $this->user();

        Notifier::send('chan_qa.news', $u);
        $this->assertSame(1, $this->inboxCount($u), 'the inbox row arrives');
        $this->assertSame([], $this->emailed(), 'no preference row and the type is off by default: no Mailable');

        Notifier::send('password_changed', $u);
        $this->assertSame([$u->email], $this->emailed(), 'system is on by default');
    }

    public function test_a_feature_that_declares_default_email_true_is_mailed_without_a_choice(): void
    {
        $this->plantFeatureEvent(true);
        $u = $this->user();

        Notifier::send('chan_qa.news', $u);

        $this->assertSame([$u->email], $this->emailed());
    }

    public function test_turning_a_default_off_type_on_stores_one_row_and_turning_it_off_again_removes_it(): void
    {
        $this->plantFeatureEvent(false);
        $u = $this->user();
        Sanctum::actingAs($u);
        $row = fn () => collect($this->getJson('/api/notifications/settings')->json('data.groups'))->flatMap(fn ($g) => $g['types'])->firstWhere('key', 'chan_qa.news');
        $this->assertFalse($row()['email'], 'off by default in the settings too');

        $this->putJson('/api/notifications/settings', ['type' => 'chan_qa.news', 'channel' => 'email', 'enabled' => true])->assertOk();
        $this->assertSame(1, UserNotificationPref::query()->where('user_id', $u->id)->count());
        $this->assertTrue($row()['email']);
        Notifier::send('chan_qa.news', $u);
        $this->assertSame([$u->email], $this->emailed());

        $this->putJson('/api/notifications/settings', ['type' => 'chan_qa.news', 'channel' => 'email', 'enabled' => false])->assertOk();
        $this->assertSame(0, UserNotificationPref::query()->where('user_id', $u->id)->count(), 'back to the default is no row');
    }

    public function test_a_feature_type_is_not_mailed_by_default_and_support_is(): void
    {
        $this->plantFeatureEvent(false);
        $u = $this->user();
        Sanctum::actingAs($u);
        $types = collect($this->getJson('/api/notifications/settings')->json('data.groups'))->flatMap(fn ($g) => $g['types'])->keyBy('key');

        $this->assertTrue($types['system']['email']);
        $this->assertTrue($types['support']['email']);
        $this->assertFalse($types['chan_qa.news']['email']);
        $this->assertTrue($types['chan_qa.news']['in_app']);
    }

    public function test_the_settings_list_a_feature_type_only_while_the_feature_is_on(): void
    {
        $u = $this->user();
        Sanctum::actingAs($u);
        $keys = fn () => collect($this->getJson('/api/notifications/settings')->json('data.groups'))->flatMap(fn ($g) => $g['types'])->pluck('key')->all();

        $this->assertContains('support', $keys());
        $this->assertNotContains('chan_qa.news', $keys(), 'nothing installed sends anything else');
        // `announcement` is the type of the customer_service feature (its template row is planted wherever that feature is installed): listed with the feature on, gone with it off or not installed
        if (! (\App\Support\FeatureSwitchModules::featureInstalled('customer_service') && \App\Services\AppFeatureService::isEnable('customer_service'))) {
            $this->assertNotContains('announcement', $keys());
        }

        $this->plantFeatureEvent(false);
        $this->assertContains('chan_qa.news', $keys(), 'the feature plants its event: its type shows');

        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'chan_qa'], ['status' => 0]);
        \App\Services\AppFeatureService::forgetStatus('chan_qa');
        $this->assertNotContains('chan_qa.news', $keys(), 'the feature is switched off: the type goes');

        \App\Models\AppFeature::query()->where('slug', 'chan_qa')->update(['status' => 1]);
        \App\Services\AppFeatureService::forgetStatus('chan_qa');
        $this->assertContains('chan_qa.news', $keys(), 'switched on again: it is back');
    }

    public function test_an_event_with_no_type_is_never_mailed(): void
    {
        $u = $this->user();
        \App\Models\NotificationTemplate::query()->where('key', 'ticket_closed')->update(['type_key' => null]);

        Notifier::send('ticket_closed', $u);

        $this->assertSame(1, $this->inboxCount($u));
        $this->assertSame([], $this->emailed());
    }

    public function test_a_provider_registered_type_gets_both_switches(): void
    {
        NotificationTypes::register('chan_qa.toggle', 'notification_types.chan_qa_toggle', 'chan_qa');
        $this->assertTrue(NotificationTypes::canSwitch('chan_qa.toggle', 'email'));
        $this->assertTrue(NotificationTypes::canSwitch('chan_qa.toggle', 'in_app'));
        $this->assertFalse(NotificationTypes::canSwitch('system', 'in_app'));
        $this->assertTrue(NotificationTypes::canSwitch('system', 'email'));
        $this->assertFalse(NotificationTypes::canSwitch('chan_qa.toggle', 'push'));
    }

    public function test_push_is_folded_into_in_app_and_email_is_added_when_a_row_is_planted(): void
    {
        NotificationTemplates::plant([
            'chan_qa.news' => [
                'audience' => 'user', 'channels' => ['push', 'in_app'], 'variables' => [], 'enabled' => true, 'mandatory' => false, 'editable' => true,
                'type' => null, 'message_type' => null, 'texts' => ['en' => ['title' => 'T', 'body' => 'B']],
            ],
            'chan_qa.popup' => [
                'audience' => 'user', 'channels' => ['dialog'], 'variables' => [], 'enabled' => true, 'mandatory' => false, 'editable' => true,
                'type' => null, 'message_type' => null, 'texts' => ['en' => ['title' => 'T', 'body' => 'B']],
            ],
        ], null);

        $this->assertSame('in_app,email', NotificationTemplate::query()->where('key', 'chan_qa.news')->value('channels'));
        $this->assertSame('dialog', NotificationTemplate::query()->where('key', 'chan_qa.popup')->value('channels'));
    }

    public function test_a_row_that_still_says_push_is_read_as_in_app(): void
    {
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->first();
        $row->update(['channels' => 'push,in_app,email']);

        $this->assertSame(['in_app', 'email'], $row->fresh()->channelList());
    }
}

final class ChannelsRecordingPush implements PushProvider
{
    /** @var list<array{tokens:array,title:string,body:string}> */
    public array $sent = [];

    public function key(): string
    {
        return 'channels-recording';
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
        $this->sent[] = ['tokens' => $tokens, 'title' => $title, 'body' => $body];

        return null;
    }
}
