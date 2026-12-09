<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Notifications;

use App\Contracts\PushProvider;
use App\Helpers\CustomNotification;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\AgencyAdminNotifications;
use Modules\AgencyApp\Services\AgencyNotifier;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Owner 11-15: a feature's notifications are on the notifications page (a type the user switches), their texts on the templates page
 * (one row per event) and the base Notifier is the only sender. The agencies sent all ten straight (Common::send_firebase_notification
 * + Common::sendOfficialMessage), with no type and no template.
 */
final class AgencyNotificationsThroughNotifierTest extends AgencyRegressionTestCase
{
    private const EVENTS = [
        'agencies.creation_accepted' => ['accept-agency', 'agencies_requests'],
        'agencies.creation_rejected' => ['accept-agency', 'agencies_requests'],
        'agencies.join_request' => ['agency-join-request', 'agencies_requests'],
        'agencies.join_accepted' => ['accept-agency-app', 'agencies_requests'],
        'agencies.join_rejected' => ['agency-reject-request', 'agencies_requests'],
        'agencies.admin_added' => ['agency-add-admin', 'agencies_admins'],
        'agencies.admin_removed' => ['agency-remove-admin', 'agencies_admins'],
        'agencies.remaining_diamonds' => ['remaining-diamonds', 'agencies_earnings'],
        'agencies.remaining_coins' => ['remaining-diamonds', 'agencies_earnings'],
        'agencies.target_achieved' => ['achieve-target-monthly', 'agencies_earnings'],
    ];

    private object $push;

    protected function requiredTables(): array
    {
        return ['users', 'agencies', 'notification_templates', 'official_messages'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', array_keys(self::EVENTS))->get()->each->delete();

        [$defs, $problems] = NotificationTemplates::parseSlot($this->manifest()['slots']['notification_types'] ?? [], 'agencies');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'agencies');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-agencies';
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
        (new SettingsService())->set(PushProviders::SETTING, 'recording-agencies');
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);
    }

    private function member(string $lan = 'en', string $name = 'Mona'): User
    {
        return $this->makeUser(['lan' => $lan, 'name' => $name, 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0]);
    }

    private function agency(array $overrides = []): Agency
    {
        return Agency::withoutGlobalScopes()->findOrFail($this->insertAgency(['name' => 'Stars', 'img' => 'agencies/stars.png'] + $overrides));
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

    public function test_every_event_is_a_template_of_the_feature_with_its_type_and_message_type(): void
    {
        $rows = NotificationTemplate::query()->where('feature_slug', 'agencies')->where('audience', 'user')->get()->keyBy('key');

        $this->assertEqualsCanonicalizing(array_keys(self::EVENTS), $rows->keys()->all());
        $staff = NotificationTemplate::query()->where('feature_slug', 'agencies')->where('audience', 'admin')->pluck('type_key', 'key')->all();
        $this->assertSame(['agencies.creation_request' => 'agencies_creation_requests'], $staff, 'the one staff event: a new agency request');
        foreach (['notification_types.admin_agencies_creation_requests', 'notification_types.admin_agencies_creation_requests.description'] as $key) {
            $this->assertNotSame($key, __($key, [], 'en'), $key);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', __($key, [], 'ar'), $key);
        }
        foreach (self::EVENTS as $key => [$messageType, $type]) {
            $this->assertSame($messageType, $rows[$key]->message_type, $key);
            $this->assertSame($type, $rows[$key]->type_key, $key);
            $this->assertSame('user', $rows[$key]->audience, $key);
        }
        foreach ($this->manifest()['slots']['notification_types'] as $event) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $event['texts']['ar']['body'], $event['key'] . ' has an Arabic text');
        }
    }

    public function test_the_three_types_are_on_the_notifications_page_with_names_in_both_languages(): void
    {
        foreach (['agencies_requests', 'agencies_admins', 'agencies_earnings'] as $type) {
            $this->assertTrue(NotificationTypes::has($type), $type);
            $label = NotificationTypes::get($type)['label'];
            $this->assertSame('agencies', NotificationTypes::get($type)['group']);
            foreach ([$label, $label . '.description'] as $key) {
                $en = __($key, [], 'en');
                $ar = __($key, [], 'ar');
                $this->assertNotSame($key, $en, "{$key} has an English text");
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar, "{$key} has an Arabic text");
            }
        }
    }

    public function test_a_creation_decision_reaches_the_applicant_through_the_notifier(): void
    {
        $accepted = $this->member();
        $refused = $this->member();

        app(AgencyNotifier::class)->acceptRequestAgency($accepted);
        app(AgencyNotifier::class)->refuseRequestAgency($refused);

        [$row, $push] = $this->delivered($accepted);
        $this->assertSame('Your agency creation request has been accepted', $row->content);
        $this->assertSame(CustomNotification::appNameOrBrand('en'), $push['title']);
        $this->assertSame('accept-agency', $push['options']['messageType']);
        $this->assertSame('agencies_requests', $push['data']['notification_type']);

        [$row, $push] = $this->delivered($refused);
        $this->assertSame('Your agency creation request has been rejected', $row->content);
        $this->assertSame('accept-agency', $push['options']['messageType']);
    }

    public function test_a_join_request_tells_the_owner_in_his_own_language(): void
    {
        $owner = $this->member('ar', 'Owner');
        $asker = $this->member('en', 'Karim');
        $agency = $this->agency(['app_owner_id' => $owner->id]);

        app(AgencyNotifier::class)->agencyJoinRequest($agency, $asker);

        [$row, $push] = $this->delivered($owner);
        $this->assertSame('Karim يريد الانضمام إلى وكالتك Stars', $row->content);
        $this->assertSame('agency-join-request', $push['options']['messageType']);
        $this->assertSame($owner->id, (int) $push['data']['user_id']);
        $this->assertSame(0, OfficialMessage::query()->where('user_id', $asker->id)->count(), 'the one who asked gets nothing');
    }

    public function test_a_join_decision_names_the_agency(): void
    {
        $agency = $this->agency();
        $in = $this->member();
        $out = $this->member();

        app(AgencyNotifier::class)->acceptAgencyApp($agency, $in);
        app(AgencyNotifier::class)->rejectAgency($agency, $out);

        [$row, $push] = $this->delivered($in);
        $this->assertSame('Congrats! Your request to join the agency Stars is accepted', $row->content);
        $this->assertSame('accept-agency-app', $push['options']['messageType']);
        $this->assertSame($agency->id, (int) $push['data']['agency_id']);

        [$row, $push] = $this->delivered($out);
        $this->assertSame('Your request to join the agency Stars has been rejected.', $row->content);
        $this->assertSame('agency-reject-request', $push['options']['messageType']);
    }

    public function test_an_agency_admin_is_told_when_added_and_when_removed(): void
    {
        $agency = $this->agency();
        $added = $this->member();
        $removed = $this->member();

        AgencyAdminNotifications::added($agency->id, $added);
        AgencyAdminNotifications::removed($agency->id, $removed);

        [$row, $push] = $this->delivered($added);
        $this->assertSame('You have been added as an admin to the agency: Stars', $row->content);
        $this->assertSame('agency-add-admin', $push['options']['messageType']);
        $this->assertSame('agencies_admins', $push['data']['notification_type']);

        [$row, $push] = $this->delivered($removed);
        $this->assertSame('You have been removed as an admin from the agency: Stars', $row->content);
        $this->assertSame('agency-remove-admin', $push['options']['messageType']);
    }

    public function test_the_remaining_value_says_diamonds_or_coins(): void
    {
        $diamonds = $this->member();
        $coins = $this->member('ar');

        app(AgencyNotifier::class)->remainingDiamonds($diamonds, 'diamonds', 10, 250);
        app(AgencyNotifier::class)->remainingDiamonds($coins, 'coins', 10, 40);

        [$row, $push] = $this->delivered($diamonds);
        $this->assertSame('250 diamonds were added from the remaining value of month 10 to the current month', $row->content);
        $this->assertSame('remaining-diamonds', $push['options']['messageType']);
        $this->assertSame('agencies_earnings', $push['data']['notification_type']);

        [$row] = $this->delivered($coins);
        $this->assertSame('تمت إضافة 40 كوينز قيمة متبقية من شهر 10 إلى الشهر الحالي', $row->content);
    }

    public function test_an_achieved_target_names_the_host_and_his_agency(): void
    {
        $agency = $this->agency();
        $host = $this->member('en', 'Hana');
        $host->forceFill(['agency_id' => $agency->id])->save();

        app(AgencyNotifier::class)->target($host->id);

        [$row, $push] = $this->delivered($host);
        $this->assertStringStartsWith('Congrats! Hana, you achieved a new target in Stars.', $row->content);
        $this->assertSame('achieve-target-monthly', $push['options']['messageType']);
    }

    public function test_the_admin_can_switch_an_event_off_on_the_templates_page(): void
    {
        $user = $this->member();
        NotificationTemplate::query()->where('key', 'agencies.creation_accepted')->update(['enabled' => 0]);

        app(AgencyNotifier::class)->acceptRequestAgency($user);

        $this->assertSame(0, OfficialMessage::query()->where('user_id', $user->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    public function test_a_signed_out_member_gets_the_inbox_row_and_no_push(): void
    {
        $user = $this->member();
        $user->forceFill(['is_logout' => 1])->save();

        app(AgencyNotifier::class)->acceptRequestAgency($user);

        $this->assertSame(1, OfficialMessage::query()->where('user_id', $user->id)->count());
        $this->assertSame([], $this->push->sent);
    }

    /** no send of the feature skips the registry: a token scan, so a comment or a string does not count */
    public function test_the_two_senders_make_no_raw_send(): void
    {
        foreach (['Modules/AgencyApp/Services/AgencyNotifier.php', 'Modules/AgencyApp/Services/AgencyAdminNotifications.php'] as $file) {
            $calls = [];
            foreach (token_get_all((string) file_get_contents(base_path($file))) as $t) {
                if (is_array($t) && $t[0] === T_STRING && in_array($t[1], ['sendOfficialMessage', 'send_firebase_notification', 'sendNotificationWithImage', 'sendTranslated'], true)) {
                    $calls[] = $t[1];
                }
            }
            $this->assertSame([], $calls, $file);
        }
    }
}
