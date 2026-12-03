<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Features\FeatureRegistry;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The base knows the notification types it sends itself (`system`) and no feature by name: a feature's type is registered by the feature
 * when it is installed and goes with it. The notifications screen of the app answers every name in the caller's language.
 */
class NotificationTypesBelongToTheirFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        NotificationTypes::flush();
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    /** @return list<string> */
    private static function featureNames(): array
    {
        $names = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $slug = json_decode((string) file_get_contents($file), true)['slug'] ?? null;
            if (is_string($slug)) {
                $names[] = $slug;
            }
            $names[] = basename(dirname($file));
        }

        return array_values(array_unique($names));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_no_file_of_the_base_notification_registry_names_a_feature(): void
    {
        $files = ['app/Services/Notifications/NotificationTypes.php', 'app/Services/Notifications/NotificationCatalog.php', 'app/Services/Notifications/Notifier.php',
            'app/Services/Notifications/NotificationTemplates.php', 'app/Http/Controllers/Api/V1/UserNotificationPrefsController.php'];
        $names = self::featureNames();
        $this->assertNotEmpty($names);
        foreach ($files as $file) {
            $code = (string) file_get_contents(base_path($file));
            foreach ($names as $name) {
                $this->assertDoesNotMatchRegularExpression('/[\'"]' . preg_quote($name, '/') . '[\'".:]|Modules\\\\' . preg_quote($name, '/') . '\\\\/i', $code, "{$file} names the feature {$name}");
            }
        }
    }

    public function test_the_base_language_files_carry_no_notification_type_but_its_own(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $keys = array_keys(json_decode((string) file_get_contents(resource_path("lang/{$locale}.json")), true));
            $types = array_values(array_filter($keys, fn ($k) => str_starts_with($k, 'notification_types.')));
            $foreign = array_values(array_filter($types, fn ($k) => ! preg_match('/^notification_types\.(system|admin_[a-z_]+)(\.description)?$/', $k)));
            $this->assertSame([], $foreign, $locale);
        }
    }

    public function test_every_template_row_of_a_feature_belongs_to_a_feature_that_is_installed(): void
    {
        NotificationTemplates::plantBase();
        $installed = FeatureRegistry::make()->all();
        $slugs = DB::table('notification_templates')->whereNotNull('feature_slug')->distinct()->pluck('feature_slug')->all();
        $this->assertIsArray($slugs);
        foreach ($slugs as $slug) {
            $this->assertArrayHasKey($slug, $installed, "a notification row of '{$slug}' is left behind, the feature is not installed (the registry refused it: " . (FeatureRegistry::make()->failed()[ucfirst(str_replace('_', '', ucwords($slug, '_')))] ?? json_encode(array_map(fn ($v) => substr((string) $v, 0, 160), FeatureRegistry::make()->failed()))) . ')');
        }
    }

    /** @return array{0:list<string>, 1:array} every name the screen answers, and the body */
    private function screen(string $locale): array
    {
        Cache::flush();
        NotificationTypes::flush();
        if (FeatureRegistry::make()->has('profile')) {
            NotificationTypes::register('profile.qa_name', 'notification_types.system', 'profile');
        }
        Sanctum::actingAs(User::factory()->create());
        $data = $this->withHeaders(['X-localization' => $locale])->getJson('/api/notifications/settings')->assertOk()->json('data');
        $names = [];
        foreach ($data['groups'] as $group) {
            $names[] = $group['label'];
            foreach ($group['types'] as $type) {
                $names[] = $type['label'];
                $this->assertNotNull($type['description'], "{$type['key']} has no description in {$locale}");
                $names[] = $type['description'];
            }
        }

        return [$names, $data];
    }

    public function test_the_screen_answers_every_name_in_arabic_and_none_is_a_key_or_english(): void
    {
        [$names, $data] = $this->screen('ar');
        $this->assertNotEmpty($data['groups']);
        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)+$/', $name, 'a raw key');
            // a name that is one of the words kept in English in every language (the `BD` feature) is the owner's rule, not a missing translation
            if (in_array($name, \App\Support\I18n\Glossary::KEEP, true)) {
                continue;
            }
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $name, "'{$name}' is not Arabic");
        }
    }

    public function test_the_screen_answers_every_name_in_english_and_none_is_a_key(): void
    {
        [$names] = $this->screen('en');
        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)+$/', $name, 'a raw key');
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $name, "'{$name}' is not English");
        }
    }

    /** @param list<string> $groups @return array<string,string> group key => label, as the screen answers it */
    private function groupLabels(string $locale, array $groups): array
    {
        Cache::flush();
        NotificationTypes::flush();
        foreach ($groups as $slug) {
            NotificationTypes::register($slug . '.qa_label', 'notification_types.system', $slug);
        }
        Sanctum::actingAs(User::factory()->create());
        $data = $this->withHeaders(['X-localization' => $locale])->getJson('/api/notifications/settings')->assertOk()->json('data');

        return collect($data['groups'])->pluck('label', 'key')->all();
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_group_is_labelled_with_the_translated_name_of_its_feature_in_each_language(): void
    {
        $features = ['profile', 'chat'];
        $statuses = tempnam(sys_get_temp_dir(), 'ms');
        file_put_contents($statuses, json_encode(['Profile' => true, 'Chat' => true]));
        config(['modules.activators.file.explicit' => $statuses]);
        // any other module name answers false: a template row of another feature registers its group, and a partial mock has no app (a name it was not told answers with the real call and a null error)
        Module::partialMock()->shouldReceive('has', 'isEnabled')->andReturnUsing(fn (string $m): bool => in_array($m, ['Profile', 'Chat'], true));
        foreach (["profile" => "Profile", "chat" => "Chat"] as $ns => $module) {
            app('translator')->addNamespace($ns, base_path("Modules/{$module}/Resources/lang"));
        }
        $this->assertSame($features, array_keys(FeatureRegistry::make()->all()) === ['chat', 'profile'] ? $features : [], 'both features load');
        foreach (['ar', 'en'] as $locale) {
            $labels = $this->groupLabels($locale, $features);
            foreach ($features as $slug) {
                $expected = (require base_path("Modules/" . ucfirst($slug) . "/Resources/lang/{$locale}/feature.php"))['name'];
                $this->assertNotSame(FeatureRegistry::make()->get($slug)['name']['key'], $expected, "{$slug} has no name in {$locale}");
                $this->assertSame($expected, $labels[$slug], "{$slug} in {$locale}");
            }
        }
        @unlink($statuses);
    }

    public function test_a_group_without_a_manifest_is_the_slug_made_readable(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $this->assertSame('Some Slug', $this->groupLabels($locale, ['some_slug'])['some_slug'], $locale);
        }
    }
}
