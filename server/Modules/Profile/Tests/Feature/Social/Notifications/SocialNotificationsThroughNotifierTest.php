<?php

namespace Modules\Profile\Tests\Feature\Social\Notifications;

use App\Contracts\PushProvider;
use App\Helpers\CustomNotification;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\Profile\Social\Services\SocialNotifier;
use Tests\TestCase;

/** The follow, profile-visit and friend-request notifications are this feature's own types: declared in feature.json, sent by the base Notifier. */
class SocialNotificationsThroughNotifierTest extends TestCase
{
    use DatabaseTransactions;

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();

        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'profile');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-social';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-social');
    }

    private function pair(): array
    {
        return [
            User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-receiver', 'is_logout' => 0, 'name' => 'Receiver']),
            User::factory()->create(['lan' => 'en', 'name' => 'Karim']),
        ];
    }

    public function test_the_events_are_planted_from_the_manifest_with_their_message_types(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'profile')->pluck('message_type', 'key')->all();

        ksort($rows);
        $this->assertSame(['profile.follow' => 'follow', 'profile.followers_news' => 'followers-news', 'profile.friend_request' => 'friend-request', 'profile.friend_request_accepted' => 'friend-request-accepted', 'profile.visit_profile' => 'visit-profile'], $rows);
    }

    public function test_a_follow_writes_the_inbox_row_and_pushes_with_the_senders_name(): void
    {
        [$receiver, $sender] = $this->pair();

        app(SocialNotifier::class)->follow($receiver, $sender);

        $row = OfficialMessage::query()->where('user_id', $receiver->id)->firstOrFail();
        $this->assertSame('Karim followed you', $row->content);
        $this->assertSame($sender->id, (int) $row->from_user_id);
        $this->assertCount(1, $this->push->sent);
        $this->assertSame(CustomNotification::appNameOrBrand('en'), $this->push->sent[0]['title']);
        $this->assertSame('Karim followed you', $this->push->sent[0]['body']);
        $this->assertSame('follow', $this->push->sent[0]['options']['messageType']);
        $this->assertSame(['tok-receiver'], $this->push->sent[0]['tokens']);
    }

    public function test_visit_uses_its_own_text_and_message_type(): void
    {
        [$receiver, $sender] = $this->pair();

        app(SocialNotifier::class)->visitProfile($receiver, $sender);

        $app = CustomNotification::appNameOrBrand('en');
        $this->assertSame($app, $this->push->sent[0]['title']);
        $this->assertSame('Karim visited your profile', $this->push->sent[0]['body']);
        $this->assertSame('visit-profile', $this->push->sent[0]['options']['messageType']);
        $this->assertSame($receiver->id, (int) $this->push->sent[0]['data']['user_id']);
    }

    public function test_a_signed_out_receiver_gets_the_inbox_row_but_no_push(): void
    {
        [$receiver, $sender] = $this->pair();
        $receiver->forceFill(['is_logout' => 1])->save();

        app(SocialNotifier::class)->follow($receiver, $sender);

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $receiver->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    public function test_the_admin_can_switch_the_event_off(): void
    {
        [$receiver, $sender] = $this->pair();
        NotificationTemplate::query()->where('key', 'profile.follow')->update(['enabled' => 0]);

        app(SocialNotifier::class)->follow($receiver, $sender);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $receiver->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    public function test_a_friend_request_tells_the_receiver_in_both_languages_and_carries_the_request_id(): void
    {
        [$receiver, $sender] = $this->pair();

        app(SocialNotifier::class)->friendRequest($receiver, $sender, 77);

        $this->assertSame('Karim sent you a friend request', $this->push->sent[0]['body']);
        $this->assertSame('friend-request', $this->push->sent[0]['options']['messageType']);
        $this->assertSame(['tok-receiver'], $this->push->sent[0]['tokens']);
        $this->assertSame(77, (int) $this->push->sent[0]['data']['request_id']);
        $this->assertSame($sender->id, (int) $this->push->sent[0]['data']['user_id']);
        $this->assertSame(1, OfficialMessage::query()->where('user_id', $receiver->id)->count());

        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $types = collect($manifest['slots']['notification_types'])->keyBy('key');
        $this->assertStringContainsString('طلب صداقة', $types['profile.friend_request']['texts']['ar']['body']);
        $this->assertStringContainsString('{sender}', $types['profile.friend_request']['texts']['ar']['body']);
    }

    public function test_an_accepted_request_tells_the_one_who_asked(): void
    {
        [$asker, $accepter] = $this->pair();

        app(SocialNotifier::class)->friendRequestAccepted($asker, $accepter);

        $this->assertSame('Karim accepted your friend request', $this->push->sent[0]['body']);
        $this->assertSame('friend-request-accepted', $this->push->sent[0]['options']['messageType']);
        $this->assertSame(['tok-receiver'], $this->push->sent[0]['tokens']);
    }

    public function test_the_base_names_none_of_them(): void
    {
        $base = (string) file_get_contents(base_path('app/Helpers/CustomNotification.php'));

        foreach (['function follow', 'function visitProfile'] as $gone) {
            $this->assertStringNotContainsString($gone, $base);
        }
    }
}
