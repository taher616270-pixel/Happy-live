<?php

namespace Modules\Profile\Tests\Feature\Social\Notifications;

use App\Contracts\PushProvider;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Services\ProfileService;
use Modules\Profile\Social\Jobs\SendNotificationToAllFollowers;
use Modules\Profile\Social\Services\SocialNotifier;
use Tests\TestCase;

/**
 * The profile owns what it tells people: the visit notice and the news to the followers are events of slots.notification_types
 * (a type the person can switch off, a template the admin edits, a text in both languages), sent with Notifier; and every panel permission
 * of the feature has its English text translated in the feature's ar.json (the role screen shows __(name)).
 */
class ProfileOwnsItsNotificationsAndPermissionNamesTest extends TestCase
{
    use DatabaseTransactions;

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Cache::flush();
        NotificationTypes::flush();

        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        $this->assertSame([], $problems);
        NotificationTemplate::query()->where('feature_slug', 'profile')->delete();
        NotificationTemplates::plant($defs, 'profile');
        NotificationTypes::flush();

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public bool $fail = false;

            public function key(): string
            {
                return 'recording-profile-own';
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
                if ($this->fail) {
                    throw new \RuntimeException('push is down');
                }
                $this->sent[] = compact('tokens', 'title', 'body', 'data', 'options');

                return null;
            }
        };
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'recording-profile-own');
    }

    private function createProfile(User $user): void
    {
        $request = Request::create('/profile', 'POST', ['bio' => 'hello']);
        $request->setUserResolver(fn () => $user);
        app(ProfileService::class)->updateProfile($request);
    }

    private function follower(string $lan, string $token, int $isLogout = 0): User
    {
        return User::factory()->create(['lan' => $lan, 'notification_id' => $token, 'is_logout' => $isLogout]);
    }

    private function follows(User $follower, User $owner): void
    {
        DB::table('follows')->insert(['user_id' => $follower->id, 'followed_user_id' => $owner->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_profile_has_no_welcome_of_its_own_the_account_welcome_is_the_only_one(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $keys = array_column($manifest['slots']['notification_types'], 'key');
        $this->assertNotContains('profile.welcome', $keys);
        $this->assertSame([], NotificationTemplate::query()->where('key', 'profile.welcome')->pluck('key')->all());
        $this->assertFalse(NotificationTypes::has('profile_welcome'));

        $user = User::factory()->create(['lan' => 'en', 'name' => 'Karim', 'notification_id' => 'tok-w', 'is_logout' => 0]);
        DB::table('profiles')->where('user_id', $user->id)->delete();
        $this->createProfile($user);

        $this->assertTrue(DB::table('profiles')->where('user_id', $user->id)->exists());
        $this->assertSame([], $this->push->sent, 'saving the profile sends nothing: the welcome is the account welcome of the base');
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $user->id)->count());
    }

    public function test_the_migration_removes_an_old_welcome_row_with_its_texts_and_choices_and_only_that(): void
    {
        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_16_100000_remove_the_dead_profile_welcome_notice.php');
        $user = User::factory()->create();
        $row = NotificationTemplate::query()->create(['key' => 'profile.welcome', 'audience' => 'user', 'feature_slug' => 'profile', 'channels' => 'push,in_app', 'title' => 'W', 'body' => 'W', 'variables' => 'app,name', 'type_key' => 'profile_welcome', 'message_type' => 'welcome', 'enabled' => true, 'mandatory' => false, 'editable' => true, 'sort' => 99]);
        $keyId = DB::table('translation_keys')->where('ref_table', 'notification_templates')->where('ref_id', $row->id)->value('id');
        DB::table('user_notification_prefs')->insert([
            ['user_id' => $user->id, 'type_key' => 'profile_welcome', 'channel' => 'in_app', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $user->id, 'type_key' => 'profile_visit', 'channel' => 'in_app', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $other = NotificationTemplate::query()->create(['key' => 'other.welcome', 'audience' => 'user', 'feature_slug' => 'other', 'channels' => 'push', 'title' => 'O', 'body' => 'O', 'variables' => 'app', 'type_key' => 'other_welcome', 'enabled' => true, 'mandatory' => false, 'editable' => true, 'sort' => 98]);
        $visit = NotificationTemplate::query()->where('key', 'profile.visit_profile')->value('id');

        $migration->up();

        $this->assertFalse(DB::table('notification_templates')->where('key', 'profile.welcome')->exists());
        if ($keyId !== null) {
            $this->assertFalse(DB::table('translation_keys')->where('id', $keyId)->exists());
        }
        $this->assertFalse(DB::table('user_notification_prefs')->where('user_id', $user->id)->where('type_key', 'profile_welcome')->exists());
        $this->assertTrue(DB::table('user_notification_prefs')->where('user_id', $user->id)->where('type_key', 'profile_visit')->exists());
        $this->assertTrue(DB::table('notification_templates')->where('id', $other->id)->exists(), 'a row of another feature is never touched');
        $this->assertTrue(DB::table('notification_templates')->where('id', $visit)->exists());

        $migration->up();
        $this->assertTrue(DB::table('notification_templates')->where('id', $visit)->exists(), 'running again changes nothing');
    }

    public function test_a_push_that_is_down_never_fails_the_save_of_the_profile(): void
    {
        $user = User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-w3', 'is_logout' => 0]);
        DB::table('profiles')->where('user_id', $user->id)->delete();
        $this->push->fail = true;

        $this->createProfile($user);

        $this->assertTrue(DB::table('profiles')->where('user_id', $user->id)->exists());
    }
    public function test_the_visit_notice_has_a_switch_that_closes_it(): void
    {
        $host = User::factory()->create(['lan' => 'ar', 'notification_id' => 'tok-v', 'is_logout' => 0]);
        $visitor = User::factory()->create(['lan' => 'en', 'name' => 'Sara']);

        Sanctum::actingAs($host);
        $types = collect($this->getJson('/api/notifications/settings', ['X-localization' => 'ar'])->assertOk()->json('data.groups'))->firstWhere('key', 'profile')['types'];
        $visit = collect($types)->firstWhere('key', 'profile_visit');
        $this->assertSame('زيارات الملف الشخصي', $visit['label']);
        $this->assertNotEmpty($visit['description']);

        $this->putJson('/api/notifications/settings', ['type' => 'profile_visit', 'channel' => 'in_app', 'enabled' => false])->assertOk();
        app(SocialNotifier::class)->visitProfile($host, $visitor);

        $this->assertSame([], $this->push->sent);
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $host->id)->count());
    }

    public function test_the_news_to_the_followers_is_pushed_in_each_readers_language_to_the_signed_in_ones_with_no_inbox_row(): void
    {
        $owner = User::factory()->create(['name' => 'Nour']);
        $ar = $this->follower('ar', 'TOK-AR');
        $en = $this->follower('en', 'TOK-EN');
        $out = $this->follower('en', 'TOK-OUT', 1);
        $off = $this->follower('en', 'TOK-OFF');
        foreach ([$ar, $en, $out, $off] as $f) {
            $this->follows($f, $owner);
        }
        Sanctum::actingAs($off);
        $this->putJson('/api/notifications/settings', ['type' => 'profile_followers_news', 'channel' => 'in_app', 'enabled' => false])->assertOk();

        (new SendNotificationToAllFollowers($owner->id, 'test-news', ['en' => ':name has news', 'ar' => ':name عنده خبر']))->handle();

        $byToken = [];
        foreach ($this->push->sent as $s) {
            foreach ($s['tokens'] as $t) {
                $byToken[$t] = $s;
            }
        }
        $this->assertSame(['TOK-AR', 'TOK-EN'], collect(array_keys($byToken))->sort()->values()->all(), 'the signed-out and the one who switched it off are skipped');
        $this->assertSame('Nour عنده خبر', $byToken['TOK-AR']['body']);
        $this->assertSame('Nour has news', $byToken['TOK-EN']['body']);
        $this->assertSame('test-news', $byToken['TOK-EN']['options']['messageType']);
        $this->assertSame('profile_followers_news', $byToken['TOK-EN']['data']['notification_type']);
        $this->assertSame(0, OfficialMessage::query()->whereIn('user_id', [$ar->id, $en->id])->count(), 'push only: nothing lands in the inbox');
    }

    public function test_the_news_with_no_type_or_no_text_sends_nothing(): void
    {
        $owner = User::factory()->create();
        $this->follows($this->follower('en', 'TOK-X'), $owner);

        (new SendNotificationToAllFollowers($owner->id))->handle();
        (new SendNotificationToAllFollowers($owner->id, 'news', []))->handle();

        $this->assertSame([], $this->push->sent);
    }

    public function test_every_type_of_the_profile_is_translated_and_every_event_has_one(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $en = json_decode((string) file_get_contents(base_path('Modules/Profile/Resources/lang/en.json')), true);
        $ar = json_decode((string) file_get_contents(base_path('Modules/Profile/Resources/lang/ar.json')), true);
        $types = [];
        foreach ($manifest['slots']['notification_types'] as $event) {
            $this->assertNotEmpty($event['type'] ?? null, $event['key'] . ' has no type the person can switch off');
            $this->assertNotSame('', trim($event['texts']['ar']['body']));
            $types[] = $event['type'];
        }
        $this->assertSame(['profile_follow', 'profile_followers_news', 'profile_friend_request', 'profile_friend_request_accepted', 'profile_visit'], collect($types)->sort()->values()->all());
        foreach ($types as $type) {
            foreach (["notification_types.{$type}", "notification_types.{$type}.description"] as $key) {
                $this->assertNotSame('', trim((string) ($en[$key] ?? '')), "{$key} en");
                $this->assertNotSame('', trim((string) ($ar[$key] ?? '')), "{$key} ar");
            }
        }
    }

    public function test_every_event_reaches_the_phone_and_the_inbox_through_in_app_with_both_languages(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        foreach ($manifest['slots']['notification_types'] as $event) {
            $this->assertContains('in_app', $event['channels'], $event['key']);
            $this->assertNotSame('', trim($event['texts']['en']['body']), $event['key']);
            $this->assertNotSame('', trim($event['texts']['ar']['title']), $event['key']);
        }
    }

    public function test_every_panel_permission_name_is_translated_in_arabic(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $ar = json_decode((string) file_get_contents(base_path('Modules/Profile/Resources/lang/ar.json')), true);
        $names = [];
        foreach ($manifest['slots']['panel_permissions'] as $p) {
            $this->assertNotEmpty($p['name'] ?? null, $p['key']);
            $this->assertNotEmpty($p['name_ar'] ?? null, $p['key']);
            $names[$p['name']] = $p['name_ar'];
            // the Arabic panel finds the English text of the name as a key of the feature's ar.json
            $this->assertSame($p['name_ar'], $ar[$p['name']] ?? null, $p['key'] . ' (' . $p['name'] . ')');
        }
        $this->assertCount(11, $names);
    }

    public function test_the_migration_gives_the_visit_row_of_an_older_server_its_type_and_leaves_a_set_one(): void
    {
        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_15_100000_give_the_profile_visit_notice_its_switch.php');

        NotificationTemplate::query()->where('key', 'profile.visit_profile')->update(['type_key' => null]);
        $migration->up();
        $this->assertSame('profile_visit', NotificationTemplate::query()->where('key', 'profile.visit_profile')->value('type_key'));

        NotificationTemplate::query()->where('key', 'profile.visit_profile')->update(['type_key' => 'set_by_an_admin']);
        $migration->up();
        $this->assertSame('set_by_an_admin', NotificationTemplate::query()->where('key', 'profile.visit_profile')->value('type_key'));
        $migration->down();
        $this->assertSame('set_by_an_admin', NotificationTemplate::query()->where('key', 'profile.visit_profile')->value('type_key'));
    }
}
