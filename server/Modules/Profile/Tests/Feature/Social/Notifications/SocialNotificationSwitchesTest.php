<?php

namespace Modules\Profile\Tests\Feature\Social\Notifications;

use App\Contracts\PushProvider;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Services\SocialNotifier;
use Tests\TestCase;

/** The follow and friend-request notifications each have a switch in the notification settings, in the reader's language; a closed switch sends no push and no inbox row. */
class SocialNotificationSwitchesTest extends TestCase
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
        // rows of an earlier version have no type yet: the migration gives them one; here they are planted fresh from the manifest
        \App\Models\NotificationTemplate::query()->where('feature_slug', 'profile')->delete();
        NotificationTemplates::plant($defs, 'profile');
        NotificationTypes::flush();

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-switches';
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
        };
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'recording-switches');
    }

    private function settings(User $user, string $lang = 'ar'): array
    {
        Sanctum::actingAs($user);
        $groups = $this->getJson('/api/notifications/settings', ['X-localization' => $lang])->assertOk()->json('data.groups');

        return collect($groups)->firstWhere('key', 'profile')['types'] ?? [];
    }

    public function test_the_settings_list_the_switches_of_the_profile_in_arabic(): void
    {
        $user = User::factory()->create(['lan' => 'ar']);
        $types = collect($this->settings($user))->keyBy('key');

        $this->assertSame(['profile_follow', 'profile_followers_news', 'profile_friend_request', 'profile_friend_request_accepted', 'profile_visit'], $types->keys()->sort()->values()->all());
        $this->assertSame('المتابعون الجدد', $types['profile_follow']['label']);
        $this->assertSame('طلبات الصداقة', $types['profile_friend_request']['label']);
        $this->assertSame('قبول طلبات الصداقة', $types['profile_friend_request_accepted']['label']);
        foreach ($types as $type) {
            $this->assertNotEmpty($type['description']);
            $this->assertStringNotContainsString('notification_types.', $type['label'] . $type['description']);
            $this->assertTrue($type['in_app']);
        }
        $this->assertSame('New followers', collect($this->settings($user, 'en'))->keyBy('key')['profile_follow']['label']);
    }

    public function test_the_follow_switch_closes_the_push_and_the_inbox(): void
    {
        $receiver = User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-r', 'is_logout' => 0, 'name' => 'Receiver']);
        $sender = User::factory()->create(['lan' => 'en', 'name' => 'Karim']);
        Sanctum::actingAs($receiver);
        $this->putJson('/api/notifications/settings', ['type' => 'profile_follow', 'channel' => 'in_app', 'enabled' => false])->assertOk();

        app(SocialNotifier::class)->follow($receiver, $sender);

        $this->assertSame([], $this->push->sent, 'a closed switch sends no push');
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $receiver->id)->count());

        app(SocialNotifier::class)->friendRequest($receiver, $sender, 1);
        $this->assertCount(1, $this->push->sent, 'the other switches are not touched');
    }
}
