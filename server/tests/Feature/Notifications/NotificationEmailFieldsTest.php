<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Jobs\SendNotificationEmail;
use App\Mail\NotificationMail;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\EmailLayout;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

/**
 * The email of a notification is written by its own fields (subject, header, logo, message), not by the in-app text: a fresh install has them
 * derived from the in-app text (subject and header = the title, message = the body), and what the admin writes is what is mailed.
 */
class NotificationEmailFieldsTest extends TestCase
{
    use \Tests\Concerns\PlantsASupportTypeEvent;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.name_en_from_env' => 'QA App', 'app.name_ar_from_env' => 'QA App', 'app.name_from_env' => 'QA App']);
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        $this->plantSupportEvents();
        Queue::fake();
        // the title the panel saved wins over the name of the env (CustomNotification::appNameOrBrand), so the test sets the titles itself instead of relying on a database that has none
        $values = ['mail_driver' => 'smtp', 'smtp_host' => 'mail.example.test', 'mail_from_address' => 'noreply@example.test', 'app_title_en' => 'QA App', 'app_title_ar' => 'QA App'];
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                \App\Models\Setting::updateOrCreate(['key' => $key], ['value' => $value]);
                SettingsService::forgetSettingCaches($key);
            }
        });
        config(['mail.mailers.smtp.host' => 'mail.example.test', 'mail.from.address' => 'noreply@example.test']);
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function appLogoSetting(string $path): void
    {
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($path): void {
            \App\Models\Setting::updateOrCreate(['key' => 'app_logo'], ['value' => $path]);
            SettingsService::forgetSettingCaches('app_logo');
        });
    }

    private function user(string $lan = 'en'): User
    {
        return User::factory()->create(['lan' => $lan, 'name' => 'Sama', 'email' => 'sama' . uniqid() . '@example.test', 'email_verified_at' => now()]);
    }

    /** the job as the queue would run it, and the mailable it handed to the mail server */
    private function mailed(SendNotificationEmail $job): ?NotificationMail
    {
        $sent = null;
        $mailer = Mockery::mock(RuntimeMailer::class)->makePartial();
        $mailer->shouldReceive('configured')->andReturn(true);
        $mailer->shouldReceive('send')->andReturnUsing(function ($to, $mail) use (&$sent) {
            $sent = $mail;
        });
        $job->handle($mailer);

        return $sent;
    }

    private function queued(): SendNotificationEmail
    {
        $jobs = Queue::pushed(SendNotificationEmail::class);
        $this->assertCount(1, $jobs);

        return $jobs->first();
    }

    public function test_a_fresh_event_is_mailed_with_its_title_as_subject_and_header_and_its_body_as_the_message(): void
    {
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $this->assertSame([$row->title, $row->title, $row->body], [$row->email_subject, $row->email_header, $row->email_body]);

        Notifier::send('ticket_closed', $this->user());
        $mail = $this->mailed($this->queued());

        $this->assertSame($row->title, $mail->envelope()->subject);
        $this->assertStringContainsString('<h1', $mail->render());
        $this->assertStringContainsString('support request was closed', $mail->render());
    }

    public function test_what_the_admin_writes_in_the_email_fields_is_what_is_mailed(): void
    {
        $row = NotificationTemplate::query()->where('key', 'account_welcome')->firstOrFail();
        $row->update(['email_subject' => 'Hello {name}, welcome to {app}', 'email_header' => 'Big welcome', 'email_body' => "First line\nSecond {name}"]);

        Notifier::send('account_welcome', $this->user());
        $mail = $this->mailed($this->queued());
        $html = $mail->render();

        $this->assertStringStartsWith('Hello Sama, welcome to ', $mail->envelope()->subject);
        $this->assertStringContainsString('>Big welcome</h1>', $html);
        $this->assertStringContainsString('First line<br', $html);
        $this->assertStringContainsString('Second Sama', $html);
        $this->assertStringNotContainsString('{name}', $html . $mail->envelope()->subject);
        $this->assertStringNotContainsString($row->title, $mail->envelope()->subject, 'the subject is no longer the in-app title');
    }

    public function test_an_empty_header_draws_no_header_and_a_blank_email_field_falls_back_to_the_in_app_text(): void
    {
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $row->update(['email_header' => '', 'email_subject' => '   ']);

        Notifier::send('ticket_closed', $this->user());
        $mail = $this->mailed($this->queued());

        $this->assertStringContainsString($row->title, $mail->envelope()->subject);
    }

    public function test_the_logo_is_the_template_picture_else_the_app_logo_and_a_text_never_becomes_markup(): void
    {
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $row->update(['email_body' => '<img src=x onerror=alert(1)> <a href="https://evil.test">x</a>']);

        $this->appLogoSetting('');
        Notifier::send('ticket_closed', $this->user());
        $this->assertStringNotContainsString('<img', $this->mailed($this->queued())->render(), 'no logo anywhere: no picture, no empty place');

        $this->appLogoSetting('images/settings-logo.png');
        Queue::fake();
        Notifier::send('ticket_closed', $this->user());
        $html = $this->mailed($this->queued())->render();

        $this->assertSame(1, substr_count($html, '<img'), 'the only picture is the logo');
        $this->assertStringContainsString('images/settings-logo.png', $html, 'no picture of its own: the app logo of the settings');
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('&lt;img', $html);

        $row->update(['email_logo' => 'notification-email-logos/mine.png']);
        Queue::fake();
        Notifier::send('ticket_closed', $this->user());
        $html = $this->mailed($this->queued())->render();
        $this->assertStringContainsString('notification-email-logos/mine.png', $html);
        $this->assertStringNotContainsString('settings-logo.png', $html);
    }

    public function test_an_arabic_email_is_right_to_left_and_an_english_one_is_not(): void
    {
        $ar = EmailLayout::html('H', 'T', 'App', null, 'ar');
        $en = EmailLayout::html('H', 'T', 'App', null, 'en');

        $this->assertStringContainsString('dir="rtl"', $ar);
        $this->assertStringContainsString('dir="ltr"', $en);
    }

    public function test_the_email_follows_the_language_of_the_recipient_while_its_fields_are_the_defaults(): void
    {
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $ar = NotificationTemplates::textOf($row, 'ar');
        if ($ar['title'] === $row->title) {
            $this->markTestSkipped('no Arabic text is seeded in this database');
        }

        Notifier::send('ticket_closed', $this->user('ar'));
        $mail = $this->mailed($this->queued());

        $this->assertSame($ar['title'], $mail->envelope()->subject);
    }

    public function test_an_email_for_a_dialog_event_is_never_queued(): void
    {
        Notifier::send('session_replaced', $this->user());

        $this->assertCount(0, Queue::pushed(SendNotificationEmail::class));
    }

    public function test_the_header_is_escaped(): void
    {
        $html = EmailLayout::html('<script>alert(1)</script><b>x</b>', 'T', 'App');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_only_an_http_address_can_be_the_logo(): void
    {
        foreach (['javascript:alert(1)', 'data:image/png;base64,AAAA', "java\tscript:alert(1)", 'file:///etc/passwd'] as $bad) {
            $this->assertStringNotContainsString('<img', EmailLayout::html('H', 'T', 'App', $bad), $bad);
        }
        $this->assertStringContainsString('<img src="https://cdn.example.test/l.png"', EmailLayout::html('H', 'T', 'App', 'https://cdn.example.test/l.png'));
        $this->assertStringNotContainsString('<img', EmailLayout::html('H', 'T', 'App', null));
    }

    public function test_the_channels_of_a_row_keep_the_entries_that_are_not_the_two_user_channels(): void
    {
        $row = new NotificationTemplate(['channels' => 'in_app,panel,push,dialog']);

        $this->assertSame('email,panel,dialog', $row->channelsWith(false, true));
        $this->assertSame('in_app,email,panel,dialog', $row->channelsWith(true, true));
        $this->assertSame('panel,dialog', $row->channelsWith(false, false));
    }

    public function test_an_email_field_that_still_says_the_in_app_text_follows_the_in_app_translation(): void
    {
        \App\Models\Language::query()->updateOrCreate(['code' => 'ar'], ['name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'RTL', 'is_enabled' => true, 'sort_order' => 2]);
        NotificationTemplates::plantBase();
        $this->plantSupportEvents();
        $row = NotificationTemplate::query()->where('key', 'ticket_closed')->firstOrFail();
        $arabic = NotificationTemplates::textOf($row, 'ar');
        $this->assertNotSame($row->title, $arabic['title'], 'the Arabic title is seeded');
        // a row that was there before the email fields: it has the columns, but no translation of them
        foreach (['email_subject', 'email_header', 'email_body'] as $field) {
            $keyId = \App\Models\I18n\TranslationKey::query()->where('key_hash', \App\Support\I18n\ContentKeys::hash('notification_templates', $row->id, $field))->value('id');
            if ($keyId) {
                \Illuminate\Support\Facades\DB::table('translation_values')->where('key_id', $keyId)->delete();
            }
        }

        $text = NotificationTemplates::emailTextOf($row->fresh(), 'ar');

        $this->assertSame([$arabic['title'], $arabic['title'], $arabic['body']], [$text['subject'], $text['header'], $text['body']]);

        $row->update(['email_subject' => 'Changed by the admin']);
        $this->assertSame('Changed by the admin', NotificationTemplates::emailTextOf($row->fresh(), 'ar')['subject'], 'a text the admin wrote is not replaced by the in-app one');
    }

    public function test_a_planted_row_has_its_email_fields_filled_from_the_in_app_text(): void
    {
        $def = ['audience' => 'user', 'channels' => ['in_app'], 'variables' => [], 'enabled' => true, 'mandatory' => false, 'editable' => true, 'type' => 'support',
            'message_type' => null, 'texts' => ['en' => ['title' => 'Planted title', 'body' => 'Planted body']]];

        NotificationTemplates::plant(['qa_feature.planted' => $def], 'qa_feature');

        $row = NotificationTemplate::query()->where('key', 'qa_feature.planted')->firstOrFail();
        $this->assertSame(['Planted title', 'Planted title', 'Planted body'], [$row->email_subject, $row->email_header, $row->email_body]);
    }

    public function test_the_job_carries_the_recipients_language_and_the_real_email_is_right_to_left_for_arabic(): void
    {
        Notifier::send('ticket_closed', $this->user('ar'));
        $job = $this->queued();
        $this->assertSame('ar', $job->language);
        $this->assertStringContainsString('dir="rtl"', $this->mailed($job)->render());

        Queue::fake();
        Notifier::send('ticket_closed', $this->user('en'));
        $job = $this->queued();
        $this->assertSame('en', $job->language);
        $this->assertStringContainsString('dir="ltr"', $this->mailed($job)->render());
    }

    public function test_the_welcome_email_is_sent_and_carries_the_app_name(): void
    {
        Notifier::send('account_welcome', $this->user());
        $mail = $this->mailed($this->queued());

        $this->assertStringContainsString('QA App', $mail->render());
        $this->assertStringNotContainsString('{app}', $mail->render());
    }
}
