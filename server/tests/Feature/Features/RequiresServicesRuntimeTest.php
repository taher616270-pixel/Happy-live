<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Admin\Controllers\AppFeatureController;
use App\Console\Commands\FeatureInstall;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Services\SettingsService;
use App\Support\ExternalServices;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * requires_services at run time: the registry answers "is the service set up", the app is told in /config/settings, feature:install warns and still
 * installs, and the Features page of the panel draws a badge and, while the service is missing, a notice with the link to set it up.
 */
final class RequiresServicesRuntimeTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            (new SettingsService())->set($row, '');
        }
        $this->pusher(true);
        $this->root = sys_get_temp_dir() . '/requires-services-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Demo', 0777, true);
        file_put_contents($this->root . '/Modules/Demo/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0', 'app_switch' => 'demo_switch',
            'requires_services' => ['pusher'],
        ]));
        file_put_contents($this->root . '/modules_statuses.json', json_encode(['Demo' => true]));
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(glob($this->root . '/Modules/Demo/*') ?: []) as $f) {
            @unlink($f);
        }
        @rmdir($this->root . '/Modules/Demo');
        @rmdir($this->root . '/Modules');
        @unlink($this->root . '/modules_statuses.json');
        @rmdir($this->root);
        parent::tearDown();
    }

    private function pusher(bool $on): void
    {
        $v = $on ? ['qa-key', 'qa-secret', '1', 'eu'] : ['', '', '', ''];
        config([
            'broadcasting.connections.pusher.key' => $v[0], 'broadcasting.connections.pusher.secret' => $v[1],
            'broadcasting.connections.pusher.app_id' => $v[2], 'broadcasting.connections.pusher.cluster' => $v[3],
        ]);
    }

    private function registry(): FeatureRegistry
    {
        return new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json', null, [], FirstPartyCatalogue::none());
    }

    public function test_the_registry_knows_pusher_and_answers_whether_it_is_set_up(): void
    {
        $this->assertSame(['pusher'], ExternalServices::keys());
        $this->assertTrue(ExternalServices::available('pusher'));
        $this->assertSame([], ExternalServices::missing(['pusher']));

        $this->pusher(false);
        $this->assertFalse(ExternalServices::available('pusher'));
        $this->assertSame(['pusher'], ExternalServices::missing(['pusher', 'pusher', 'unknown', 5]));
        $this->assertFalse(ExternalServices::available('unknown'), 'a key the base does not know is never available');
    }

    public function test_each_service_has_a_translated_name_and_a_settings_page_in_the_panel(): void
    {
        $this->assertSame('Pusher', ExternalServices::label('pusher'));
        $this->assertStringEndsWith('/third-party-settings?svc=tpPusher', ExternalServices::settingsUrl('pusher'));
        $this->assertSame('', ExternalServices::settingsUrl('unknown'));
    }

    public function test_the_app_is_told_which_services_are_set_up_and_never_a_credential(): void
    {
        $user = $this->appUser(['status' => 1]);
        $token = $user->createToken('api_token')->plainTextToken;
        $call = function () use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/config/settings');
        };

        $res = $call()->assertOk();
        $this->assertTrue($res->json('services.pusher') ?? $res->json('data.services.pusher'));
        $this->assertStringNotContainsString('qa-secret', $res->getContent());

        $this->pusher(false);
        Cache::flush();
        $res = $call()->assertOk();
        $this->assertFalse($res->json('services.pusher') ?? $res->json('data.services.pusher'));
    }

    public function test_install_warns_about_a_missing_service_and_stays_quiet_when_it_is_set_up(): void
    {
        $run = function (): string {
            $command = new FeatureInstall();
            $command->setLaravel($this->app);
            $command->setOutput(new OutputStyle(new ArrayInput([]), $out = new BufferedOutput()));
            $method = new \ReflectionMethod($command, 'warnMissingServices');
            $method->setAccessible(true);
            $method->invoke($command, ['demo'], $this->registry());

            return $out->fetch();
        };

        $this->pusher(false);
        $text = $run();
        $this->assertStringContainsString('demo', $text);
        $this->assertStringContainsString('Pusher', $text);
        $this->assertStringContainsString('third-party-settings?svc=tpPusher', $text);

        $this->pusher(true);
        $this->assertSame('', trim($run()));
    }

    public function test_the_features_page_knows_the_services_of_each_feature_by_its_switch(): void
    {
        $method = new \ReflectionMethod(AppFeatureController::class, 'servicesBySwitch');
        $method->setAccessible(true);
        $controller = (new \ReflectionClass(AppFeatureController::class))->newInstanceWithoutConstructor();

        $this->pusher(false);
        $map = $method->invoke($controller, $this->registry());

        $this->assertSame(['demo_switch'], array_keys($map));
        $this->assertSame('pusher', $map['demo_switch'][0]['key']);
        $this->assertFalse($map['demo_switch'][0]['available']);
    }

    public function test_the_badge_is_drawn_and_the_notice_only_while_the_service_is_missing(): void
    {
        $draw = fn (bool $available): string => view('admin.partials.app-feature-services', ['services' => [
            ['key' => 'pusher', 'label' => 'Pusher', 'url' => 'http://panel.test/admin/third-party-settings?svc=tpPusher', 'available' => $available],
        ]])->render();

        $missing = $draw(false);
        $this->assertStringContainsString('data-requires-service="pusher"', $missing);
        $this->assertStringContainsString('Requires Pusher', $missing);
        $this->assertStringContainsString('data-service-missing="pusher"', $missing);
        $this->assertStringContainsString('third-party-settings?svc=tpPusher', $missing);

        $ok = $draw(true);
        $this->assertStringContainsString('data-requires-service="pusher"', $ok);
        $this->assertStringNotContainsString('data-service-missing', $ok);
    }

    public function test_the_texts_exist_in_arabic_too(): void
    {
        app()->setLocale('ar');
        foreach (['Requires :service', 'Set up :service'] as $key) {
            $this->assertNotSame($key, __($key), "'{$key}' has an Arabic text");
        }
        $this->assertStringContainsString('Pusher', __('Requires :service', ['service' => 'Pusher']));
    }
}
