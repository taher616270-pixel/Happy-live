<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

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
use Modules\Invitation\Services\InvitationNotifier;
use Tests\TestCase;

/**
 * Owner 11-15: a feature's notifications are on the notifications page (a type the user switches), their texts on the templates page
 * (one row per event) and the base Notifier is the only sender. The invitation sent both of its messages straight
 * (Common::send_firebase_notification + Common::sendOfficialMessage), with no type and no template.
 */
final class InvitationNotificationsThroughNotifierTest extends TestCase
{
    use DatabaseTransactions;

    private const EVENTS = ['invite_code.commission_earned'];

    /** the join notice told the inviter what he earned for a friend's code; the join reward is gone (11-16), so is the notice */
    private const REMOVED_EVENT = 'invite_code.code_accepted';

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', [...self::EVENTS, self::REMOVED_EVENT])->get()->each->delete();

        [$defs, $problems] = NotificationTemplates::parseSlot($this->manifest()['slots']['notification_types'] ?? [], 'invite_code');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'invite_code');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-invitation';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-invitation');
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Invitation/feature.json')), true);
    }

    private function member(string $lan = 'en', string $name = 'Mona'): User
    {
        return User::factory()->create(['lan' => $lan, 'name' => $name, 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0]);
    }

    /** the one inbox row and the one push of $user, after a send */
    private function delivered(User $user): array
    {
        $rows = OfficialMessage::query()->where('user_id', $user->id)->get();
        $this->assertCount(1, $rows, 'one inbox row');
        $pushes = array_values(array_filter($this->push->sent, fn ($p) => $p['tokens'] === [$user->notification_id]));
        $this->assertCount(1, $pushes, 'one push to his phone');

        return [$rows->first(), $pushes[0]];
    }

    public function test_the_event_is_a_template_of_the_feature_with_its_type_and_the_app_message_type(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'invite_code')->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(self::EVENTS, $rows->keys()->all());
        $this->assertNull(NotificationTemplate::query()->where('key', self::REMOVED_EVENT)->first(), 'no template announces a join reward');
        $this->assertFalse(method_exists(InvitationNotifier::class, 'codeInvitationUses'));
        foreach (self::EVENTS as $key) {
            $this->assertSame('charge-action-notifaction', $rows[$key]->message_type, $key);
            $this->assertSame('invitation_rewards', $rows[$key]->type_key, $key);
            $this->assertSame('user', $rows[$key]->audience, $key);
        }
        foreach ($this->manifest()['slots']['notification_types'] as $event) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['body'], $event['key'] . ' has an Arabic text');
        }
    }

    public function test_the_type_is_on_the_notifications_page_with_names_in_both_languages(): void
    {
        $this->assertTrue(NotificationTypes::has('invitation_rewards'));
        $this->assertSame('invite_code', NotificationTypes::get('invitation_rewards')['group']);
        $label = NotificationTypes::get('invitation_rewards')['label'];
        foreach ([$label, $label . '.description'] as $key) {
            $this->assertNotSame($key, __($key, [], 'en'), "{$key} has an English text");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($key, [], 'ar'), "{$key} has an Arabic text");
        }
    }

    public function test_a_commission_tells_the_inviter_the_coins_added(): void
    {
        $user = $this->member('en', 'Mona');

        app(InvitationNotifier::class)->UserEarnedInvitation($user, 120);

        [$row, $push] = $this->delivered($user);
        $this->assertSame('Through the invitation code 🎉 Congratulations Mona, 120 coins have been added to your account', $row->content);
        $this->assertSame('charge-action-notifaction', $push['options']['messageType']);
        $this->assertEquals(120, $push['data']['coins']);
    }

    public function test_the_admin_can_switch_an_event_off_on_the_templates_page(): void
    {
        $user = $this->member();
        NotificationTemplate::query()->where('key', 'invite_code.commission_earned')->update(['enabled' => 0]);

        app(InvitationNotifier::class)->UserEarnedInvitation($user, 10);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $user->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    public function test_a_signed_out_inviter_gets_the_inbox_row_and_no_push(): void
    {
        $user = $this->member();
        $user->forceFill(['is_logout' => 1])->save();

        app(InvitationNotifier::class)->UserEarnedInvitation($user, 10);

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $user->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    /** what the Notifier is handed, exactly: the event, the one recipient, the text variables and the push data (a stray variable or a wrong recipient is a defect even when the text hides it) */
    public function test_the_notice_hands_the_notifier_exactly_its_event_recipient_and_variables(): void
    {
        $seen = [];
        $spy = \Mockery::mock(\App\Services\Notifications\Notifier::class);
        $spy->shouldReceive('deliver')->once()->andReturnUsing(function ($event, $to, $vars, $opts) use (&$seen) {
            $seen[$event] = [$to, $vars, $opts];

            return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => null];
        });
        $this->app->instance(\App\Services\Notifications\Notifier::class, $spy);
        $inviter = $this->member('en', 'Mona');

        app(InvitationNotifier::class)->UserEarnedInvitation($inviter, 120);

        $this->assertEqualsCanonicalizing(self::EVENTS, array_keys($seen));
        $this->assertSame($inviter->id, $seen['invite_code.commission_earned'][0]->id);
        $this->assertEquals(['coins' => 120], $seen['invite_code.commission_earned'][1]);
        $this->assertEquals(['data' => ['coins' => 120]], $seen['invite_code.commission_earned'][2]);
    }

    /** the invitation or the charge has already happened: a sender that throws is swallowed by the notice, never raised to the caller */
    public function test_the_notice_swallows_a_sender_that_fails(): void
    {
        $broken = \Mockery::mock(\App\Services\Notifications\Notifier::class);
        $broken->shouldReceive('deliver')->once()->andThrow(new \RuntimeException('the push provider is down'));
        $this->app->instance(\App\Services\Notifications\Notifier::class, $broken);
        $user = $this->member();

        app(InvitationNotifier::class)->UserEarnedInvitation($user, 10);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $user->id)->count());
    }

    /** a token scan, so a comment or a string does not count */
    public function test_the_notifier_makes_no_raw_send(): void
    {
        $calls = [];
        foreach (token_get_all((string) file_get_contents(base_path('Modules/Invitation/Services/InvitationNotifier.php'))) as $t) {
            if (is_array($t) && $t[0] === T_STRING && in_array($t[1], ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'], true)) {
                $calls[] = $t[1];
            }
        }
        $this->assertSame([], $calls);
    }
}
