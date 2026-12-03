<?php

namespace Modules\Chat\Tests\Feature;

use App\Contracts\PushProvider;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/**
 * The chat message is a notification type the user can switch: it is listed in the notification settings in the user's language
 * once the chat is installed, and a user who switched it off gets no push for a message.
 */
final class ChatNotificationSettingTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private ChatSettingRecordingPush $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Cache::flush();
        $this->openChatSwitches('chat', 'chat_groups');
        \App\Models\NotificationTemplate::query()->whereIn('key', ['chat.message', 'chat_groups.message'])->delete();
        foreach (['Chat' => 'chat', 'ChatGroups' => 'chat_groups'] as $module => $slug) {
            $manifest = json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
            NotificationTemplates::plant(NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], $slug)[0], $slug);
        }
        NotificationTypes::flush();
        $this->push = new ChatSettingRecordingPush();
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'chat-setting-recording');
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function user(): User
    {
        return User::factory()->create(['lan' => 'ar', 'notification_id' => 'tok-' . uniqid(), 'is_logout' => 0, 'name' => 'Sama']);
    }

    private function typesOf(string $group, string $locale): array
    {
        $groups = collect($this->withHeaders(['X-localization' => $locale])->getJson('/api/notifications/settings')->assertOk()->json('data.groups'));

        return collect($groups->firstWhere('key', $group)['types'] ?? [])->keyBy('key')->all();
    }

    public function test_the_chat_message_is_in_the_notification_settings_in_the_users_language(): void
    {
        Sanctum::actingAs($this->user());

        $ar = $this->typesOf('chat', 'ar');
        $this->assertArrayHasKey('chat.message', $ar);
        $this->assertSame('رسائل الدردشة', $ar['chat.message']['label']);
        $this->assertNotEmpty($ar['chat.message']['description']);
        $this->assertSame('Chat messages', $this->typesOf('chat', 'en')['chat.message']['label']);
    }

    public function test_the_group_message_is_in_the_notification_settings_when_the_groups_are_installed(): void
    {
        if (! \App\Support\FeatureSwitchModules::featureInstalled('chat_groups')) {
            $this->markTestSkipped('chat_groups is not installed in this database');
        }
        Sanctum::actingAs($this->user());

        $this->assertSame('رسائل المجموعات', $this->typesOf('chat_groups', 'ar')['chat_groups.message']['label']);
    }

    public function test_an_install_that_planted_the_row_before_the_type_existed_gets_it_from_the_migration(): void
    {
        \App\Models\NotificationTemplate::query()->whereIn('key', ['chat.message', 'chat_groups.message'])->update(['type_key' => null]);
        NotificationTypes::flush();
        Sanctum::actingAs($this->user());
        $this->assertArrayNotHasKey('chat.message', $this->typesOf('chat', 'en'));

        foreach (['Chat/Database/Migrations/2026_11_10_000300_give_the_message_notification_its_type', 'ChatGroups/Database/Migrations/2026_11_10_000310_give_the_group_message_notification_its_type'] as $file) {
            (require base_path("Modules/{$file}.php"))->up();
        }
        NotificationTypes::flush();

        $this->assertArrayHasKey('chat.message', $this->typesOf('chat', 'en'));
        $this->assertSame('chat_groups.message', \App\Models\NotificationTemplate::query()->where('key', 'chat_groups.message')->value('type_key'));
    }

    public function test_the_groups_type_migration_has_its_own_name_and_running_it_again_changes_nothing(): void
    {
        $seen = [];
        foreach (['Chat', 'ChatGroups', 'ChatChannels', 'CustomerService'] as $module) {
            foreach (glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: [] as $file) {
                $seen[basename($file, '.php')][] = $module;
            }
        }
        $twice = array_filter($seen, fn (array $modules) => count($modules) > 1);
        $this->assertSame([], $twice, 'one migration name in two modules: the migrator runs only one of them, and the inventory cannot be written');

        $migration = require base_path('Modules/ChatGroups/Database/Migrations/2026_11_10_000310_give_the_group_message_notification_its_type.php');
        \App\Models\NotificationTemplate::query()->where('key', 'chat_groups.message')->update(['type_key' => null]);
        $migration->up();
        $migration->up();
        $this->assertSame('chat_groups.message', \App\Models\NotificationTemplate::query()->where('key', 'chat_groups.message')->value('type_key'));

        \App\Models\NotificationTemplate::query()->where('key', 'chat_groups.message')->update(['type_key' => 'set.by.the.admin']);
        $migration->up();
        $this->assertSame('set.by.the.admin', \App\Models\NotificationTemplate::query()->where('key', 'chat_groups.message')->value('type_key'), 'a type that is already set is not touched');
    }

    public function test_a_user_who_switched_the_chat_push_off_gets_none(): void
    {
        $off = $this->user();
        $on = $this->user();
        UserNotificationPref::query()->create(['user_id' => $off->id, 'type_key' => 'chat.message', 'channel' => 'in_app', 'enabled' => false]);

        Notifier::sendSafely('chat.message', [$off->id, $on->id], ['sender' => 'Sama', 'message' => 'hi'], ['channels' => ['push']]);

        $tokens = array_merge(...array_column($this->push->sent, 'tokens') ?: [[]]);
        $this->assertSame([$on->notification_id], $tokens, 'only the user who left it on is pushed');
    }
}

final class ChatSettingRecordingPush implements PushProvider
{
    /** @var list<array{tokens:array,title:string,body:string}> */
    public array $sent = [];

    public function key(): string
    {
        return 'chat-setting-recording';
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
        $this->sent[] = ['tokens' => $tokens, 'title' => $title, 'body' => $body];

        return null;
    }
}
