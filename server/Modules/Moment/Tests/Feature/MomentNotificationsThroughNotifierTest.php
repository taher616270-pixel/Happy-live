<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Contracts\PushProvider;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use App\Support\I18n\OneTranslatedName;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Services\MomentNotifier;
use Tests\TestCase;

/**
 * Owner 11-15: a feature's notifications are on the notifications page (a type the user switches), their texts on the templates page
 * (one row per event), the base Notifier is the only sender, and every panel permission is named by a translation key. The moments sent
 * the comment, the like and the gift straight (send_firebase_notification + sendOfficialMessage), with no type and no template.
 */
final class MomentNotificationsThroughNotifierTest extends TestCase
{
    use DatabaseTransactions;

    private const EVENTS = ['moments.comment', 'moments.like', 'moments.gift'];
    private const TYPES = ['moment_comments', 'moment_likes', 'moment_gifts'];

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', self::EVENTS)->get()->each->delete();

        [$defs, $problems] = NotificationTemplates::parseSlot($this->manifest()['slots']['notification_types'] ?? [], 'moments');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'moments');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-moment';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-moment');
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Moment/feature.json')), true);
    }

    private function member(string $lan = 'en', string $name = 'Mona'): User
    {
        return User::factory()->create(['lan' => $lan, 'name' => $name, 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0]);
    }

    private function momentOf(User $author): Moment
    {
        return Moment::query()->create(['user_id' => $author->id, 'description' => 'p']);
    }

    private function gift(): object
    {
        return (object) ['name' => 'Rose', 'img' => 'gifts/rose.png'];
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

    public function test_the_three_events_are_templates_of_the_feature_with_their_type_and_message_type(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'moments')->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(self::EVENTS, $rows->keys()->all());
        $expect = ['moments.comment' => ['moment_comments', 'moment-comment'], 'moments.like' => ['moment_likes', 'like-moment'], 'moments.gift' => ['moment_gifts', 'send-moment-gift']];
        foreach ($expect as $key => [$type, $messageType]) {
            $this->assertSame($type, $rows[$key]->type_key, $key);
            $this->assertSame($messageType, $rows[$key]->message_type, $key);
            $this->assertSame('user', $rows[$key]->audience, $key);
        }
        foreach ($this->manifest()['slots']['notification_types'] as $event) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['body'], $event['key'] . ' has an Arabic text');
        }
    }

    public function test_the_types_are_on_the_notifications_page_with_names_in_both_languages(): void
    {
        foreach (self::TYPES as $type) {
            $this->assertTrue(NotificationTypes::has($type), $type);
            $label = NotificationTypes::get($type)['label'];
            foreach ([$label, $label . '.description'] as $key) {
                $this->assertNotSame($key, __($key, [], 'en'), "{$key} has an English text");
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($key, [], 'ar'), "{$key} has an Arabic text");
            }
        }
        $this->assertSame('الهدايا على لحظاتك', __('notification_types.moment_gifts', [], 'ar'));
    }

    public function test_a_comment_reaches_the_author_in_his_language_with_the_commenter_and_the_moment(): void
    {
        $en = $this->member('en', 'Author');
        $ar = $this->member('ar', 'Author');
        $actor = $this->member('en', 'Salma');

        app(MomentNotifier::class)->comment($this->momentOf($en), $actor);
        $momentAr = $this->momentOf($ar);
        app(MomentNotifier::class)->comment($momentAr, $actor);

        [$row, $push] = $this->delivered($en);
        $this->assertSame('Salma commented on your moment', $row->content);
        $this->assertSame('moment_comments', $row->notification_type);
        $this->assertSame($actor->id, (int) $row->from_user_id);
        $this->assertSame('moment-comment', $push['options']['messageType']);
        $this->assertSame('moment_comments', $push['data']['notification_type']);
        $this->assertEquals($row->id, $push['data']['official_message_id']);
        $this->assertSame(\App\Support\Avatar::of($actor), $push['options']['icon']);
        $this->assertSame(getDriverUrl() . '/' . \App\Support\Avatar::of($actor), $push['data']['image']);

        [$row, $push] = $this->delivered($ar);
        $this->assertSame('علّق Salma على لحظتك', $row->content);
        $this->assertEquals($momentAr->id, $push['data']['moment_id']);
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $actor->id)->count(), 'the commenter gets nothing');
    }

    public function test_a_like_is_written_in_the_language_of_the_author_not_always_in_arabic(): void
    {
        $en = $this->member('en', 'Author');
        $actor = $this->member('en', 'Salma');
        $moment = $this->momentOf($en);

        app(MomentNotifier::class)->like($moment, $actor);

        [$row, $push] = $this->delivered($en);
        $this->assertSame('Salma liked your moment', $row->content);
        $this->assertSame('moment_likes', $row->notification_type);
        $this->assertSame('like-moment', $push['options']['messageType']);
        $this->assertEquals($moment->id, $push['data']['moment_id']);
    }

    public function test_a_gift_carries_the_gift_picture_on_the_push_and_the_sender_on_the_inbox_row(): void
    {
        $receiver = $this->member('en', 'Author');
        $sender = $this->member('en', 'Salma');

        app(MomentNotifier::class)->gift($sender, $this->gift(), $receiver, 77);

        [$row, $push] = $this->delivered($receiver);
        $this->assertSame('Salma sent you Rose on your moment', $row->content);
        $this->assertSame('moment_gifts', $row->notification_type);
        $this->assertSame($sender->id, (int) $row->from_user_id);
        $this->assertSame(\App\Support\Avatar::of($sender), $row->img);
        $this->assertSame('send-moment-gift', $push['options']['messageType']);
        $this->assertSame(getImagePath('gifts/rose.png'), $push['options']['icon']);
        $this->assertSame(getImagePath('gifts/rose.png'), $push['data']['image']);
        $this->assertEquals(77, $push['data']['moment_id']);
    }

    public function test_the_admin_can_switch_one_event_off_on_the_templates_page(): void
    {
        $author = $this->member();
        $actor = $this->member('en', 'Salma');
        NotificationTemplate::query()->where('key', 'moments.like')->update(['enabled' => 0]);

        app(MomentNotifier::class)->like($this->momentOf($author), $actor);
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $author->id)->count());

        app(MomentNotifier::class)->comment($this->momentOf($author), $actor);
        $this->assertSame(1, OfficialMessage::query()->where('user_id', $author->id)->count(), 'the comment stays');
    }

    public function test_a_signed_out_author_gets_the_inbox_row_and_no_push(): void
    {
        $author = $this->member();
        $author->forceFill(['is_logout' => 1])->save();

        app(MomentNotifier::class)->comment($this->momentOf($author), $this->member('en', 'Salma'));

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $author->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    /** what the Notifier is handed, exactly: the event, the one recipient, the text variables and the options */
    public function test_each_notice_hands_the_notifier_exactly_its_event_recipient_variables_and_options(): void
    {
        $seen = [];
        $spy = \Mockery::mock(Notifier::class);
        $spy->shouldReceive('deliver')->times(3)->andReturnUsing(function ($event, $to, $vars, $opts) use (&$seen) {
            $seen[$event] = [$to, $vars, $opts];

            return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => null];
        });
        $this->app->instance(Notifier::class, $spy);
        $author = $this->member('en', 'Author');
        $actor = $this->member('en', 'Salma');
        $moment = $this->momentOf($author);

        app(MomentNotifier::class)->comment($moment, $actor);
        app(MomentNotifier::class)->like($moment, $actor);
        app(MomentNotifier::class)->gift($actor, $this->gift(), $author, $moment->id);

        $this->assertEqualsCanonicalizing(self::EVENTS, array_keys($seen));
        $avatar = \App\Support\Avatar::of($actor);
        foreach (['moments.comment', 'moments.like'] as $event) {
            $this->assertSame($author->id, $seen[$event][0]->id, $event);
            $this->assertEquals(['sender' => 'Salma'], $seen[$event][1], $event);
            $this->assertEquals(['icon' => $avatar, 'fromUserId' => $actor->id, 'data' => ['image' => getDriverUrl() . '/' . $avatar, 'moment_id' => $moment->id]], $seen[$event][2], $event);
        }
        $this->assertSame($author->id, $seen['moments.gift'][0]->id);
        $this->assertEquals(['sender' => 'Salma', 'gift' => 'Rose'], $seen['moments.gift'][1]);
        $this->assertEquals([
            'icon' => getImagePath('gifts/rose.png'), 'image' => $avatar, 'fromUserId' => $actor->id,
            'data' => ['image' => getImagePath('gifts/rose.png'), 'moment_id' => $moment->id],
        ], $seen['moments.gift'][2]);
    }

    /** the comment, the like and above all the gift are saved and paid before the notice: a sender that throws never reaches the caller */
    public function test_the_three_notices_swallow_a_sender_that_fails(): void
    {
        $broken = \Mockery::mock(Notifier::class);
        $broken->shouldReceive('deliver')->times(3)->andThrow(new \RuntimeException('the push provider is down'));
        $this->app->instance(Notifier::class, $broken);
        $author = $this->member();
        $actor = $this->member();
        $moment = $this->momentOf($author);

        app(MomentNotifier::class)->comment($moment, $actor);
        app(MomentNotifier::class)->like($moment, $actor);
        app(MomentNotifier::class)->gift($actor, $this->gift(), $author, $moment->id);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $author->id)->count());
    }

    /** a token scan, so a comment or a string does not count */
    public function test_the_notifier_makes_no_raw_send(): void
    {
        $calls = [];
        foreach (token_get_all((string) file_get_contents(base_path('Modules/Moment/Services/MomentNotifier.php'))) as $t) {
            if (is_array($t) && $t[0] === T_STRING && in_array($t[1], ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'], true)) {
                $calls[] = $t[1];
            }
        }
        $this->assertSame([], $calls);
    }

    public function test_every_panel_permission_is_named_by_a_key_with_an_arabic_and_an_english_text(): void
    {
        $perms = $this->manifest()['slots']['panel_permissions'];
        $this->assertCount(9, $perms);
        foreach (['en', 'ar'] as $lang) {
            $texts = require base_path("Modules/Moment/Resources/lang/{$lang}/feature.php");
            foreach ($perms as $perm) {
                $this->assertMatchesRegularExpression('/^moments::feature\.permission_[a-z0-9_]+$/', $perm['name'], "{$perm['key']} is named by a translation key");
                $text = $texts[explode('.', $perm['name'], 2)[1]] ?? null;
                $this->assertIsString($text, "{$perm['key']} has a {$lang} text");
                $this->assertNotSame('', trim($text));
            }
        }
        $this->assertCount(9, array_unique(array_column($perms, 'name')), 'no two permissions share a name');
    }

    public function test_the_permission_names_show_in_arabic_on_the_permissions_page(): void
    {
        [$en, $ar] = OneTranslatedName::pair('moments::feature.permission_browse_report_moment');
        $this->assertSame('Browse moment reports', $en);
        $this->assertSame('عرض بلاغات اللحظات', $ar);
    }

    private function openRoutes(): void
    {
        \Illuminate\Support\Facades\DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    public function test_the_author_liking_or_commenting_on_his_own_moment_gets_no_notice(): void
    {
        $this->openRoutes();
        $author = $this->member('en', 'Author');
        $moment = $this->momentOf($author);
        \Laravel\Sanctum\Sanctum::actingAs($author);

        $this->postJson("/api/moment/{$moment->id}/like")->assertOk();
        $this->postJson("/api/moment/{$moment->id}/comment", ['comment' => 'mine'])->assertOk();

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $author->id)->count(), 'no inbox row to himself');
        $this->assertSame([], $this->push->sent, 'no push to himself');
    }

    public function test_like_unlike_like_again_is_one_notice_to_the_author(): void
    {
        $this->openRoutes();
        $author = $this->member('en', 'Author');
        $actor = $this->member('en', 'Salma');
        $moment = $this->momentOf($author);
        \Laravel\Sanctum\Sanctum::actingAs($actor);

        foreach ([1, 2, 3] as $_) {
            $this->postJson("/api/moment/{$moment->id}/like")->assertOk();
        }

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $author->id)->count(), 'one inbox row');
        $this->assertCount(1, array_filter($this->push->sent, fn ($p) => $p['tokens'] === [$author->notification_id]), 'one push');

        // another moment of the same author is its own notice
        $other = $this->momentOf($author);
        $this->postJson("/api/moment/{$other->id}/like")->assertOk();
        $this->assertSame(2, OfficialMessage::query()->where('user_id', $author->id)->count());
    }
}
