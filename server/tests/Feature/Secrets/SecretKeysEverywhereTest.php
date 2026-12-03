<?php

namespace Tests\Feature\Secrets;

use App\Exceptions\Handler;
use App\Support\Secrets\SecretKeys;
use App\Support\SettingsGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * One list of secret keys feeds the guard, the session flash and Telescope: a key a feature names once in feature.json is hidden everywhere.
 */
class SecretKeysEverywhereTest extends TestCase
{
    protected function tearDown(): void
    {
        SecretKeys::flush();
        SettingsGuard::flush();
        parent::tearDown();
    }

    private function declareFromManifest(): void
    {
        SecretKeys::useManifests([
            ['slug' => 'qa_gate', 'slots' => ['data' => ['secrets' => ['settings' => ['qa_gate_secret_key', 'QA_GATE_WEBHOOK']]]]],
            ['slug' => 'qa_plain', 'slots' => ['data' => []]],
        ]);
    }

    public function test_the_keys_a_feature_json_declares_are_secrets_in_lower_case(): void
    {
        $this->declareFromManifest();

        $this->assertTrue(SecretKeys::isSecret('qa_gate_secret_key'));
        $this->assertTrue(SecretKeys::isSecret('QA_GATE_WEBHOOK'));
        $this->assertFalse(SecretKeys::isSecret('qa_plain_title'));
        $this->assertContains('pusher_secret', SecretKeys::all(), 'the base keeps its own');
        $this->assertContains('paytabs_server_key', SecretKeys::all(), 'a retired add-on leaves its row a secret');
    }

    public function test_the_settings_guard_and_the_vault_list_are_the_same_list(): void
    {
        $this->declareFromManifest();
        SettingsGuard::secrets('qa_code', ['qa_declared_in_code']);

        $this->assertContains('qa_gate_secret_key', SettingsGuard::secretKeys(), 'a key from feature.json is protected from a blank write too');
        $this->assertTrue(SecretKeys::isSecret('qa_declared_in_code'), 'a key declared with SettingsGuard::secrets() is encrypted too');
    }

    public function test_a_failed_validation_does_not_flash_a_declared_secret(): void
    {
        $this->declareFromManifest();
        $request = Request::create('/admin/gateways', 'POST', [
            'qa_gate_secret_key' => 'sk_live_must_not_reach_the_session',
            'stripe_title' => 'kept',
            'paytabs_server_key' => 'a-retired-gateways-key',
            'nested' => ['qa_gate_webhook' => 'whsec_nested', 'label' => 'kept too'],
        ]);
        $request->setLaravelSession($this->app['session.store']);

        $handler = $this->app->make(Handler::class);
        $method = new \ReflectionMethod($handler, 'invalid');
        $method->setAccessible(true);
        $method->invoke($handler, $request, ValidationException::withMessages(['qa_gate_secret_key' => 'bad']));

        $old = $this->app['session.store']->get('_old_input', []);
        $this->assertSame('kept', $old['stripe_title']);
        $this->assertArrayNotHasKey('qa_gate_secret_key', $old);
        $this->assertArrayNotHasKey('paytabs_server_key', $old, 'the key of a retired add-on is a secret of the vault list');
        $this->assertArrayNotHasKey('qa_gate_webhook', $old['nested']);
        $this->assertSame('kept too', $old['nested']['label']);
    }

    public function test_telescope_is_closed_in_production_whatever_the_env_says_about_it(): void
    {
        $read = function (string $appEnv, ?string $telescope): bool {
            $saved = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null, $_ENV['TELESCOPE_ENABLED'] ?? null, $_SERVER['TELESCOPE_ENABLED'] ?? null];
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $appEnv;
            if ($telescope === null) {
                unset($_ENV['TELESCOPE_ENABLED'], $_SERVER['TELESCOPE_ENABLED']);
            } else {
                $_ENV['TELESCOPE_ENABLED'] = $_SERVER['TELESCOPE_ENABLED'] = $telescope;
            }
            try {
                return (bool) (require base_path('config/telescope.php'))['enabled'];
            } finally {
                foreach (['APP_ENV' => [0, 1], 'TELESCOPE_ENABLED' => [2, 3]] as $name => [$e, $s]) {
                    if ($saved[$e] === null) {
                        unset($_ENV[$name]);
                    } else {
                        $_ENV[$name] = $saved[$e];
                    }
                    if ($saved[$s] === null) {
                        unset($_SERVER[$name]);
                    } else {
                        $_SERVER[$name] = $saved[$s];
                    }
                }
            }
        };

        $this->assertFalse($read('production', null), 'production with no setting is closed (it used to default to open)');
        $this->assertFalse($read('production', 'true'), 'production with TELESCOPE_ENABLED=true is closed');
        $this->assertTrue($read('local', null));
        $this->assertFalse($read('local', 'false'));
    }

    public function test_telescope_hides_every_declared_secret_in_every_environment(): void
    {
        $source = (string) file_get_contents(base_path('app/Providers/TelescopeServiceProvider.php'));

        $this->assertMatchesRegularExpression('/Telescope::hideRequestParameters\(\\\\App\\\\Support\\\\Secrets\\\\SecretKeys::all\(\)\);/', $source);
        $this->assertLessThan(
            strpos($source, "environment('local')) {\n            return;"),
            strpos($source, 'SecretKeys::all()'),
            'the secrets are hidden before the local early return',
        );
    }
}
