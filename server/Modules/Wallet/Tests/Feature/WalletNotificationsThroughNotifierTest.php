<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\PushProvider;
use App\Helpers\CustomNotification;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\CoinLog;
use Modules\Wallet\Helpers\CoinHelper;
use Modules\Wallet\Services\WithdrawalNotifier;
use Tests\TestCase;

/**
 * Owner 11-15 ("every feature registers its notifications and its permission names"): the recharge notice and the two withdrawal notices
 * are events of the feature (a type the user switches off, a template the admin edits), the base Notifier is the only sender, and a notice
 * that fails never undoes the money that has already moved.
 */
final class WalletNotificationsThroughNotifierTest extends TestCase
{
    use DatabaseTransactions;

    private const EVENTS = ['wallet.recharge_succeeded', 'wallet.withdrawal_approved', 'wallet.withdrawal_rejected'];

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', self::EVENTS)->get()->each->delete();

        [$defs, $problems] = NotificationTemplates::parseSlot($this->manifest()['slots']['notification_types'] ?? [], 'wallet');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'wallet');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-wallet';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-wallet');
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
    }

    private function member(string $lan = 'en'): User
    {
        return User::factory()->create(['lan' => $lan, 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0]);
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

    public function test_the_three_events_are_templates_of_the_feature_with_a_type_and_arabic_texts(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'wallet')->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(self::EVENTS, $rows->keys()->all());
        $this->assertSame('wallet_recharge', $rows['wallet.recharge_succeeded']->type_key);
        $this->assertSame('wallet_withdrawal', $rows['wallet.withdrawal_approved']->type_key);
        $this->assertSame('wallet_withdrawal', $rows['wallet.withdrawal_rejected']->type_key);
        $this->assertSame('withdrawal-approved', $rows['wallet.withdrawal_approved']->message_type);
        $this->assertSame('withdrawal-rejected', $rows['wallet.withdrawal_rejected']->message_type);
        foreach (self::EVENTS as $key) {
            $this->assertSame('user', $rows[$key]->audience, $key);
        }
        foreach ($this->manifest()['slots']['notification_types'] as $event) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['body'], $event['key'] . ' has an Arabic text');
        }
    }

    public function test_the_two_types_are_on_the_notifications_page_with_names_in_both_languages(): void
    {
        foreach (['wallet_recharge', 'wallet_withdrawal'] as $type) {
            $this->assertTrue(NotificationTypes::has($type), $type);
            $this->assertSame('wallet', NotificationTypes::get($type)['group']);
            $label = NotificationTypes::get($type)['label'];
            foreach ([$label, $label . '.description'] as $key) {
                $this->assertNotSame($key, __($key, [], 'en'), "{$key} has an English text");
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($key, [], 'ar'), "{$key} has an Arabic text");
            }
        }
    }

    public function test_an_approved_withdrawal_tells_the_user_in_his_language_with_the_app_message_type(): void
    {
        $en = $this->member('en');
        $ar = $this->member('ar');

        app(WithdrawalNotifier::class)->withdrawalApproved($en, 25);
        app(WithdrawalNotifier::class)->withdrawalApproved($ar, 25);

        [$row, $push] = $this->delivered($en);
        $this->assertSame('Your withdrawal request of 25 has been approved.', $row->content);
        $this->assertSame(CustomNotification::appNameOrBrand('en'), $push['title']);
        $this->assertSame('withdrawal-approved', $push['options']['messageType']);
        $this->assertSame('withdrawal-approved', $push['data']['type']);
        $this->assertEquals(25, $push['data']['amount']);
        $this->assertSame('wallet_withdrawal', $push['data']['notification_type']);

        [$row] = $this->delivered($ar);
        $this->assertSame('تمت الموافقة على طلب السحب الخاص بك بمبلغ 25.', $row->content);
    }

    public function test_a_rejected_withdrawal_tells_the_user_its_own_text_and_message_type(): void
    {
        $user = $this->member('ar');

        app(WithdrawalNotifier::class)->withdrawalRejected($user, 40);

        [$row, $push] = $this->delivered($user);
        $this->assertSame('تم رفض طلب السحب الخاص بك بمبلغ 40.', $row->content);
        $this->assertSame('withdrawal-rejected', $push['options']['messageType']);
        $this->assertSame('withdrawal-rejected', $push['data']['type']);
        $this->assertEquals(40, $push['data']['amount']);
    }

    /** a mandatory event: even a row somebody switched off still reaches the user (the money confirmation is not optional) */
    public function test_a_withdrawal_notice_is_still_sent_when_its_template_row_was_switched_off(): void
    {
        $user = $this->member();
        NotificationTemplate::query()->where('key', 'wallet.withdrawal_rejected')->update(['enabled' => 0]);

        app(WithdrawalNotifier::class)->withdrawalRejected($user, 10);

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $user->id)->count());
    }

    /** what the Notifier is handed, exactly: the event, the one recipient, the text variable and the push data */
    public function test_each_withdrawal_notice_hands_the_notifier_exactly_its_event_recipient_and_amount(): void
    {
        $seen = [];
        $spy = \Mockery::mock(Notifier::class);
        $spy->shouldReceive('deliver')->twice()->andReturnUsing(function ($event, $to, $vars, $opts) use (&$seen) {
            $seen[$event] = [$to, $vars, $opts];

            return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => null];
        });
        $this->app->instance(Notifier::class, $spy);
        $user = $this->member();

        app(WithdrawalNotifier::class)->withdrawalApproved($user, 25);
        app(WithdrawalNotifier::class)->withdrawalRejected($user, 40);

        $this->assertEqualsCanonicalizing(['wallet.withdrawal_approved', 'wallet.withdrawal_rejected'], array_keys($seen));
        $this->assertSame($user->id, $seen['wallet.withdrawal_approved'][0]->id);
        $this->assertEquals(['amount' => 25], $seen['wallet.withdrawal_approved'][1]);
        $this->assertEquals(['data' => ['type' => 'withdrawal-approved', 'amount' => 25]], $seen['wallet.withdrawal_approved'][2]);
        $this->assertSame($user->id, $seen['wallet.withdrawal_rejected'][0]->id);
        $this->assertEquals(['amount' => 40], $seen['wallet.withdrawal_rejected'][1]);
        $this->assertEquals(['data' => ['type' => 'withdrawal-rejected', 'amount' => 40]], $seen['wallet.withdrawal_rejected'][2]);
    }

    /** the money already moved: a sender that throws is swallowed by both withdrawal notices */
    public function test_a_withdrawal_decision_notice_that_fails_never_raises_to_the_caller(): void
    {
        $broken = \Mockery::mock(Notifier::class);
        $broken->shouldReceive('deliver')->twice()->andThrow(new \RuntimeException('the push provider is down'));
        $this->app->instance(Notifier::class, $broken);
        $user = $this->member();

        app(WithdrawalNotifier::class)->withdrawalApproved($user, 25);
        app(WithdrawalNotifier::class)->withdrawalRejected($user, 25);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $user->id)->count());
    }

    /** the owner of the withdrawal was deleted after the decision (the relation answers null): nothing is sent and nothing raises */
    public function test_a_withdrawal_whose_user_was_deleted_sends_nothing_and_raises_nothing(): void
    {
        $spy = \Mockery::mock(Notifier::class);
        $spy->shouldReceive('deliver')->never();
        $this->app->instance(Notifier::class, $spy);
        $before = OfficialMessage::query()->count();

        app(WithdrawalNotifier::class)->withdrawalApproved(null, 25);
        app(WithdrawalNotifier::class)->withdrawalRejected(null, 25);

        $this->assertSame($before, OfficialMessage::query()->count());
    }

    /** money confirmations: the user cannot switch them off, the admin cannot switch the event off */
    public function test_the_recharge_and_withdrawal_notices_are_mandatory(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'wallet')->get();

        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertTrue((bool) $row->mandatory, $row->key);
        }
        $this->assertTrue(NotificationTypes::isMandatory('wallet_recharge'));
        $this->assertTrue(NotificationTypes::isMandatory('wallet_withdrawal'));
    }

    private function pendingRecharge(User $user, int $coins): CoinLog
    {
        if (! Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('coin_logs is the payment gateways table: this check runs where that feature is installed');
        }

        return CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'opay', 'status' => 0,
            'trx' => 'opay-notif-' . uniqid(),
        ]);
    }

    public function test_a_successful_recharge_tells_the_user_once_in_his_language_and_a_replay_tells_nothing(): void
    {
        $user = $this->member('ar');
        $log = $this->pendingRecharge($user, 500);
        $before = (int) DB::table('users')->where('id', $user->id)->value('coin_balance');

        CoinHelper::applyCoinLog($log);
        CoinHelper::applyCoinLog($log->fresh());

        [$row, $push] = $this->delivered($user);
        $this->assertSame('تم الشحن بنجاح', $row->content);
        $this->assertSame('wallet_recharge', $push['data']['notification_type']);
        $this->assertSame($before + 500, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    /** the credit is committed before the notice: a sender that throws leaves the coins in and the claim made */
    public function test_a_recharge_notice_that_fails_never_undoes_the_credit(): void
    {
        $user = $this->member();
        $log = $this->pendingRecharge($user, 500);
        $before = (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
        $broken = \Mockery::mock(Notifier::class);
        $broken->shouldReceive('deliver')->andThrow(new \RuntimeException('the inbox is down'));
        $this->app->instance(Notifier::class, $broken);

        $credited = CoinHelper::applyCoinLog($log);

        $this->assertInstanceOf(User::class, $credited);
        $this->assertSame($before + 500, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, (int) $log->fresh()->status);
    }

    /** a token scan, so a comment or a string does not count */
    public function test_the_two_senders_make_no_raw_send(): void
    {
        $calls = [];
        foreach (['Services/WithdrawalNotifier.php', 'Helpers/CoinHelper.php'] as $file) {
            foreach (token_get_all((string) file_get_contents(base_path('Modules/Wallet/' . $file))) as $t) {
                if (is_array($t) && $t[0] === T_STRING && in_array($t[1], ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'], true)) {
                    $calls[] = $file . '::' . $t[1];
                }
            }
        }
        $this->assertSame([], $calls);
    }

    /** the role screen shows __(name): the English text of the name key is a key of ar.json with its own Arabic */
    public function test_every_panel_permission_of_the_feature_and_of_withdrawal_has_an_arabic_name(): void
    {
        foreach (['Wallet', 'Withdrawal'] as $module) {
            $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
            $ar = json_decode((string) file_get_contents(base_path("Modules/{$module}/Resources/lang/ar.json")), true);
            $slug = $manifest['slug'];
            $rows = $manifest['slots']['panel_permissions'];
            $this->assertNotEmpty($rows);
            foreach ($rows as $p) {
                $name = $p['name'] ?? null;
                $this->assertIsString($name, $p['key'] . ' has a name key');
                $this->assertStringStartsWith($slug . '::feature.permissions.', $name);
                $en = trans($name, [], 'en');
                $this->assertNotSame($name, $en, $p['key'] . ' has an English text');
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', trans($name, [], 'ar'), $p['key'] . ' has an Arabic text');
                $this->assertArrayHasKey($en, $ar, $p['key'] . ': the English text is a key of ar.json');
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$en], $p['key'] . ': ar.json gives it an Arabic text');
            }
        }
    }

    public function test_the_weekly_star_coin_log_type_is_the_name_the_owner_gave_it(): void
    {
        $ar = json_decode((string) file_get_contents(base_path('Modules/Wallet/Resources/lang/ar.json')), true);

        $this->assertSame('النجمة الأسبوعية', $ar['coin_log_type_weekly_star']);
    }
}
