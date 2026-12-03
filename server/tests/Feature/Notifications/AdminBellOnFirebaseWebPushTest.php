<?php

namespace Tests\Feature\Notifications;

use App\Helpers\AdminNotificationHelper;
use App\Models\AdminNotificationPref;
use App\Models\AdminWebPushToken;
use App\Services\Notifications\AdminWebPush;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The panel bell rides Firebase Web Push, not a realtime server: AdminNotificationHelper::notify writes the row and sends an FCM data message
 * to the browsers of the staff (the open page updates its bell, the service worker draws the system notification). Nothing here needs Pusher.
 */
class AdminBellOnFirebaseWebPushTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-bell']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        // the realtime server is not configured at all: the bell must not need it
        config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => null, 'broadcasting.connections.pusher.secret' => null, 'broadcasting.connections.pusher.app_id' => null]);
    }

    private function admin(string $type = 'employee'): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-bell-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA bell',
            'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<array<string,mixed>> the data of every FCM message sent, by token */
    private function sent(): array
    {
        $out = [];
        Http::assertSent(function (Request $request) use (&$out) {
            $out[$request['message']['token']] = $request['message'];

            return true;
        });

        return $out;
    }

    public function test_notify_sends_the_notification_as_an_fcm_data_message_to_the_browsers_of_the_staff(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $staff = $this->admin();
        $other = $this->admin('employee');
        AdminWebPushToken::remember($staff, 'tok-staff-1');
        AdminWebPushToken::remember($staff, 'tok-staff-2');
        AdminWebPushToken::remember($other, 'tok-other');

        $notification = AdminNotificationHelper::notify('qa_bell_type', 'A title', 'A body');

        $messages = $this->sent();
        $this->assertSame(['tok-staff-1', 'tok-staff-2', 'tok-other'], array_keys($messages), 'one message per browser');
        $message = $messages['tok-staff-1'];
        $this->assertArrayNotHasKey('notification', $message, 'a data message: the page and the worker decide what to draw');
        $this->assertSame('admin_bell', $message['data']['kind']);
        $this->assertSame((string) $notification->id, $message['data']['id']);
        $this->assertSame('qa_bell_type', $message['data']['type']);
        $this->assertSame('A title', $message['data']['title']);
        $this->assertSame('A body', $message['data']['message']);
        $this->assertSame('0', $message['data']['silent']);
        $this->assertSame(parse_url(admin_url('notifications/' . $notification->id), PHP_URL_PATH), $message['data']['url'], 'a click opens the notification');
        $this->assertSame('high', $message['webpush']['headers']['Urgency']);
    }

    public function test_a_bell_only_notification_is_silent_for_the_worker(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        AdminWebPushToken::remember($this->admin(), 'tok-silent');

        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B', null, [], null, false);

        $this->assertSame('1', $this->sent()['tok-silent']['data']['silent']);
    }

    public function test_only_the_panels_staff_who_kept_the_type_on_are_sent_to(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $kept = $this->admin();
        $switchedOff = $this->admin();
        $notStaff = $this->admin('country');
        AdminWebPushToken::remember($kept, 'tok-kept');
        AdminWebPushToken::remember($switchedOff, 'tok-off');
        AdminWebPushToken::remember($notStaff, 'tok-not-staff');
        AdminNotificationPref::query()->insert(['admin_id' => $switchedOff, 'type_key' => 'qa_bell_type', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);

        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');

        $this->assertSame(['tok-kept'], array_keys($this->sent()));
    }

    public function test_a_token_fcm_says_is_gone_is_forgotten_and_the_rest_still_get_the_message(): void
    {
        Http::fake([
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'gone', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['name' => 'ok'], 200),
        ]);
        $staff = $this->admin();
        AdminWebPushToken::remember($staff, 'tok-dead');
        AdminWebPushToken::remember($staff, 'tok-alive');

        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');

        $this->assertSame(['tok-alive'], AdminWebPushToken::where('admin_id', $staff)->pluck('token')->all());
    }

    public function test_no_browser_registered_sends_nothing_and_a_server_without_firebase_credentials_does_not_fail(): void
    {
        Http::fake();
        $this->admin();
        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');
        Http::assertNothingSent();

        AdminWebPushToken::remember($this->admin(), 'tok-no-credentials');
        config(['app.projectName' => '']);
        Cache::forget('firebase_google_access_token');
        $notification = AdminNotificationHelper::notify('qa_bell_type', 'T2', 'B2');

        $this->assertNotNull($notification->id, 'the bell row is written whatever Firebase says');
        Http::assertNothingSent();
    }

    public function test_the_browser_config_reads_the_firebase_tab_and_the_button_needs_all_of_it(): void
    {
        $values = ['firebase_app_web_api_key' => 'AIzaQA', 'firebase_app_web_app_id' => '1:1:web:qa', 'firebase_app_web_sender_id' => '', 'firebase_app_android_sender_id' => '4242',
            'firebase_app_web_project_id' => '', 'firebase_app_android_project_id' => 'qa-project', 'firebase_app_web_vapid_key' => 'BNqaVapid'];
        \App\Helpers\Common::withGuardedKeyWrite(function () use ($values): void {
            foreach ($values as $key => $value) {
                (new SettingsService())->set($key, $value);
            }
        });
        foreach (array_keys($values) as $key) {
            SettingsService::forgetSettingCaches($key);
        }
        config(['firebase.apiKey' => null, 'firebase.appId' => null, 'firebase.vapid_key' => null, 'firebase.messagingSenderId' => null, 'firebase.projectId' => null]);

        $config = AdminWebPush::browserConfig();

        $this->assertSame('AIzaQA', $config['apiKey']);
        $this->assertSame('4242', $config['messagingSenderId'], 'the web sender id reuses the Android one when left blank');
        $this->assertSame('qa-project', $config['projectId']);
        $this->assertSame('BNqaVapid', $config['vapidKey']);
        $this->assertTrue(AdminWebPush::configured());

        \App\Helpers\Common::withGuardedKeyWrite(fn () => (new SettingsService())->set('firebase_app_web_vapid_key', ''));
        SettingsService::forgetSettingCaches('firebase_app_web_vapid_key');
        $this->assertFalse(AdminWebPush::configured(), 'without the push key the permission button stays off');
    }

    public function test_the_admin_bell_has_no_realtime_channel_left(): void
    {
        $this->assertFalse(class_exists(\App\Events\AdminNotificationCreated::class));
        $this->assertStringNotContainsString("'admin.notifications'", (string) file_get_contents(base_path('routes/channels.php')));
        $this->assertStringNotContainsString("'channel' => 'admin.notifications'", (string) file_get_contents(resource_path('views/admin/notifications/admin.blade.php')));
    }
    public function test_a_browser_fcm_could_not_reach_is_sent_to_again_alone_and_the_others_are_not_repeated(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push([], 503)->push(['name' => 'ok'], 200)->push(['name' => 'ok'], 200)]);
        $staff = $this->admin();
        AdminWebPushToken::remember($staff, 'tok-a-busy');
        AdminWebPushToken::remember($staff, 'tok-b-fine');

        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');

        $tokens = [];
        Http::assertSent(function (Request $request) use (&$tokens) {
            $tokens[] = $request['message']['token'];

            return true;
        });
        $this->assertSame(['tok-a-busy', 'tok-b-fine', 'tok-a-busy'], $tokens, 'the second attempt is for the busy browser only');
    }

    public function test_a_retry_leaves_out_the_browser_that_logged_out_since_the_first_attempt(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        AdminWebPushToken::remember($this->admin(), 'still-here');

        \App\Jobs\SendFirebaseNotificationsToAdmins::dispatchSync('T', 'B', null, null, false, ['still-here', 'logged-out'], 2);

        $this->assertSame(['still-here'], array_keys($this->sent()));
    }

    public function test_the_retry_gives_up_after_three_attempts(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response([], 503)]);
        AdminWebPushToken::remember($this->admin(), 'tok-always-busy');

        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');

        Http::assertSentCount(\App\Jobs\SendFirebaseNotificationsToAdmins::ATTEMPTS);
    }

    public function test_a_token_fcm_calls_not_a_registration_token_is_forgotten_but_a_bad_message_forgets_nobody(): void
    {
        $staff = $this->admin();
        AdminWebPushToken::remember($staff, 'tok-garbage');
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']], 400)
            ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'Invalid JSON payload received.']], 400)]);
        AdminNotificationHelper::notify('qa_bell_type', 'T', 'B');
        $this->assertSame([], AdminWebPushToken::where('admin_id', $staff)->pluck('token')->all());

        AdminWebPushToken::remember($staff, 'tok-fine');
        AdminNotificationHelper::notify('qa_bell_type', 'T2', 'B2');
        $this->assertSame(['tok-fine'], AdminWebPushToken::where('admin_id', $staff)->pluck('token')->all(), 'a refusal of the message says nothing about the token');
    }

}
