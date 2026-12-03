<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Contracts\PushProvider;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\Levels\Services\LevelNotifier;
use Tests\TestCase;

/**
 * Owner 11-15 ("what a feature hands the base"): the three messages of the levels (a wealth level up, a charm level up, a level reward) are events
 * of slots.notification_types, their two user types are on the notifications page and the base Notifier is the only sender. They were sent raw
 * (Common::send_firebase_notification + Common::sendOfficialMessage) with no type and no template.
 */
final class LevelNoticesGoThroughTheNotifierTest extends TestCase
{
    use DatabaseTransactions;

    private const EVENTS = ['levels.level_reward', 'levels.sender_level_up', 'levels.receiver_level_up'];

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', self::EVENTS)->get()->each->delete();

        [$defs, $problems] = NotificationTemplates::parseSlot($this->manifest()['slots']['notification_types'] ?? [], 'levels');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'levels');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-levels';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-levels');
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true);
    }

    private function member(string $lan = 'en', array $extra = []): User
    {
        return User::factory()->create($extra + ['lan' => $lan, 'name' => 'Mona', 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0]);
    }

    /** the one inbox row and the one push of $user */
    private function delivered(User $user): array
    {
        $rows = OfficialMessage::query()->where('user_id', $user->id)->get();
        $this->assertCount(1, $rows, 'one inbox row');
        $pushes = array_values(array_filter($this->push->sent, fn ($p) => $p['tokens'] === [$user->notification_id]));
        $this->assertCount(1, $pushes, 'one push to his phone');

        return [$rows->first(), $pushes[0]];
    }

    public function test_the_three_events_are_templates_of_the_feature_under_two_user_types(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'levels')->whereIn('key', self::EVENTS)->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(self::EVENTS, $rows->keys()->all());
        $this->assertSame('level_rewards', $rows['levels.level_reward']->type_key);
        $this->assertSame('level_up', $rows['levels.sender_level_up']->type_key);
        $this->assertSame('level_up', $rows['levels.receiver_level_up']->type_key);
        foreach ($rows as $key => $row) {
            $this->assertSame('user', $row->audience, $key);
        }
        foreach ($this->manifest()['slots']['notification_types'] as $event) {
            $this->assertEqualsCanonicalizing(['push', 'in_app'], $event['channels'], $event['key']);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['body'], $event['key'] . ' has an Arabic body');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['title'], $event['key'] . ' has an Arabic title');
        }
    }

    public function test_both_types_are_on_the_notifications_page_with_names_in_both_languages(): void
    {
        foreach (['level_up', 'level_rewards'] as $type) {
            $this->assertTrue(NotificationTypes::has($type), $type);
            $this->assertSame('levels', NotificationTypes::get($type)['group'], $type);
            $label = NotificationTypes::get($type)['label'];
            foreach ([$label, $label . '.description'] as $key) {
                $this->assertNotSame($key, __($key, [], 'en'), "{$key} has an English text");
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($key, [], 'ar'), "{$key} has an Arabic text");
            }
        }
    }

    public function test_the_sender_level_up_is_told_in_the_users_language(): void
    {
        $en = $this->member('en', ['sender_level' => 4]);
        $ar = $this->member('ar', ['sender_level' => 4]);

        app(LevelNotifier::class)->senderLevel($en->id);
        app(LevelNotifier::class)->senderLevel($ar->id);

        [$row, $push] = $this->delivered($en);
        $this->assertSame('Congratulations Mona, you reached wealth level ' . $en->total_sender_level, $row->content);
        $this->assertSame('Wealth level upgraded', $push['title']);
        [$row] = $this->delivered($ar);
        $this->assertSame('مبروك Mona، وصلت لمستوى الثراء ' . $ar->total_sender_level, $row->content);
    }

    public function test_the_receiver_level_up_and_the_reward_notice_say_their_words(): void
    {
        $u = $this->member('en', ['received_level' => 3]);
        app(LevelNotifier::class)->receiverLevel($u->id);
        [$row] = $this->delivered($u);
        $this->assertSame('Congratulations, you reached charm level ' . $u->total_received_level, $row->content);

        $a = $this->member('ar');
        app(LevelNotifier::class)->levelReward($a->id, 2, 7, 'coins');
        [$row, $push] = $this->delivered($a);
        $this->assertSame('وصلت إلى المستوى 7 وحصلت على المكافأة ' . LevelNotifier::rewardName('coins', 'ar'), $row->content);
        $this->assertSame('مبروك', $push['title']);
    }

    public function test_the_admin_who_switched_the_event_off_is_obeyed(): void
    {
        $u = $this->member('en');
        NotificationTemplate::query()->where('key', 'levels.receiver_level_up')->update(['enabled' => 0]);

        app(LevelNotifier::class)->receiverLevel($u->id);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $u->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    public function test_a_signed_out_user_gets_the_inbox_row_and_no_push(): void
    {
        $u = $this->member('en');
        $u->forceFill(['is_logout' => 1])->save();

        app(LevelNotifier::class)->senderLevel($u->id);

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $u->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    /** the exact event, recipient, variables and picture each notice hands the Notifier */
    public function test_each_notice_hands_the_notifier_exactly_its_event_recipient_variables_and_picture(): void
    {
        $this->app->instance(\Modules\Levels\Contracts\LevelTierCatalog::class, new class implements \Modules\Levels\Contracts\LevelTierCatalog {
            public function byType(int $type): array { return []; }
            public function find(int $type, int $level): ?\Modules\Levels\Contracts\LevelTierData
            {
                return new \Modules\Levels\Contracts\LevelTierData(1, $type, $level, 0, "pic-t{$type}-l{$level}.png");
            }
            public function nextAfter(int $type, int $level): ?\Modules\Levels\Contracts\LevelTierData { return null; }
            public function levelForExp(int $type, int|float $exp): ?\Modules\Levels\Contracts\LevelTierData { return null; }
        });
        $seen = [];
        $spy = \Mockery::mock(Notifier::class);
        $spy->shouldReceive('deliver')->times(3)->andReturnUsing(function ($event, $to, $vars, $opts) use (&$seen) {
            $seen[$event] = [$to, $vars, $opts];

            return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => null];
        });
        $this->app->instance(Notifier::class, $spy);
        $u = $this->member('en', ['sender_level' => 6, 'received_level' => 9]);

        $n = app(LevelNotifier::class);
        $n->senderLevel($u->id);
        $n->receiverLevel($u->id);
        $n->levelReward($u->id, 1, 9, 'nothing_known');

        $this->assertEqualsCanonicalizing(self::EVENTS, array_keys($seen));
        foreach ($seen as $event => $call) {
            $this->assertSame($u->id, $call[0]->id, $event);
        }
        $this->assertEquals(['level' => $u->total_sender_level], $seen['levels.sender_level_up'][1]);
        $this->assertEquals(['level' => $u->total_received_level], $seen['levels.receiver_level_up'][1]);
        $this->assertEquals(['level' => 9, 'reward' => 'nothing_known'], $seen['levels.level_reward'][1]);
        $this->assertSame(rtrim(\getImagePath('pic-t2-l' . $u->total_sender_level . '.png'), '/'), rtrim($seen['levels.sender_level_up'][2]['image'], '/'));
        $this->assertSame(rtrim(\getImagePath('pic-t1-l' . $u->total_received_level . '.png'), '/'), rtrim($seen['levels.receiver_level_up'][2]['image'], '/'));
        $this->assertSame(rtrim(\getImagePath('pic-t1-l9.png'), '/'), rtrim($seen['levels.level_reward'][2]['image'], '/'));
        foreach (self::EVENTS as $event) {
            $this->assertNotSame('', (string) $seen[$event][2]['icon'], $event . ' has an icon');
            $this->assertSame($seen[$event][2]['image'], $seen[$event][2]['icon'], $event . ' icon is the picture');
        }
    }

    public function test_a_notice_never_leaves_the_global_without_appends_switch_on(): void
    {
        $u = $this->member('en', ['sender_level' => 3, 'received_level' => 3]);
        $n = app(LevelNotifier::class);

        User::$withoutAppends = true;
        $n->senderLevel($u->id);
        $this->assertFalse(User::$withoutAppends, 'sender notice');

        User::$withoutAppends = true;
        $n->receiverLevel($u->id);
        $this->assertFalse(User::$withoutAppends, 'receiver notice');

        User::$withoutAppends = true;
        $n->levelReward($u->id, 1, 3, 'coins');
        $this->assertFalse(User::$withoutAppends, 'reward notice');
    }

    /** a gift or a charge reached the level and has already happened: a sender that throws never reaches it */
    public function test_a_failing_sender_never_raises_to_the_caller(): void
    {
        $broken = \Mockery::mock(Notifier::class);
        $broken->shouldReceive('deliver')->times(3)->andThrow(new \RuntimeException('the push provider is down'));
        $this->app->instance(Notifier::class, $broken);
        $u = $this->member();

        $n = app(LevelNotifier::class);
        $n->senderLevel($u->id);
        $n->receiverLevel($u->id);
        $n->levelReward($u->id, 1, 3, 'coins');

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $u->id)->count());
    }

    public function test_the_notifier_makes_no_raw_send(): void
    {
        $calls = [];
        foreach (token_get_all((string) file_get_contents(base_path('Modules/Levels/Services/LevelNotifier.php'))) as $t) {
            if (is_array($t) && $t[0] === T_STRING && in_array($t[1], ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'], true)) {
                $calls[] = $t[1];
            }
        }
        $this->assertSame([], $calls);
    }

    public function test_every_panel_permission_of_the_feature_has_a_translated_name(): void
    {
        foreach ($this->manifest()['slots']['panel_permissions'] as $p) {
            $this->assertStringStartsWith('levels::feature.permission_', (string) ($p['name'] ?? ''), $p['key']);
            $en = __($p['name'], [], 'en');
            $this->assertNotSame($p['name'], $en, $p['key'] . ' English');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($en, [], 'ar'), $p['key'] . ' Arabic');
        }
    }
}
