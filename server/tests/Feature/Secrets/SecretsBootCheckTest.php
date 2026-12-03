<?php

namespace Tests\Feature\Secrets;

use App\Providers\SecretsServiceProvider;
use App\Support\Secrets\SecretInventory;
use Tests\TestCase;

/** The boot refuses a production server that encrypts on write and has no SECRETS_KEY: from the environment only, no database. */
class SecretsBootCheckTest extends TestCase
{
    private function register(string $env, bool $encrypt, ?string $key): void
    {
        $this->app['env'] = $env;
        config(['secrets.encrypt_on_write' => $encrypt, 'secrets.key' => $key]);

        (new SecretsServiceProvider($this->app))->register();
    }

    public function test_production_with_encryption_on_and_no_key_does_not_start(): void
    {
        foreach ([null, '', '   '] as $key) {
            try {
                $this->register('production', true, $key);
                $this->fail('the boot must refuse (key ' . var_export($key, true) . ')');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('SECRETS_KEY', $e->getMessage());
            }
        }
    }

    public function test_every_other_combination_starts(): void
    {
        $key = base64_encode(random_bytes(32));
        foreach ([
            'production, encryption off, no key' => ['production', false, null],
            'local, encryption on, no key' => ['local', true, null],
            'testing, encryption on, no key' => ['testing', true, null],
        ] as $case => [$env, $encrypt, $k]) {
            $this->register($env, $encrypt, $k);
            $this->assertTrue(true, $case);
        }
    }

    private string $tree = '';

    private string $cache = '';

    protected function tearDown(): void
    {
        SecretInventory::useModulesPath(null);
        SecretInventory::useCacheFile(null);
        if ($this->tree !== '' && is_dir($this->tree)) {
            foreach (glob($this->tree . '/*/feature.json') ?: [] as $f) {
                unlink($f);
            }
            foreach (glob($this->tree . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                rmdir($d);
            }
            rmdir($this->tree);
        }
        if ($this->cache !== '' && is_file($this->cache)) {
            unlink($this->cache);
        }
        parent::tearDown();
    }

    /** a temporary Modules folder holding every module of the inventory with no feature.json, and a cache file of its own: the real tree and cache are never read */
    private function undeclaredTree(): void
    {
        $this->tree = sys_get_temp_dir() . '/secrets_boot_' . bin2hex(random_bytes(5));
        foreach (array_merge(array_keys(SecretInventory::SETTINGS), array_keys(SecretInventory::COLUMNS)) as $module) {
            mkdir($this->tree . '/' . $module, 0777, true);
        }
        $this->cache = $this->tree . '.cache.json';
        SecretInventory::useModulesPath($this->tree);
        SecretInventory::useCacheFile($this->cache);
    }

    public function test_production_with_the_encryption_on_and_a_key_still_stops_while_a_secret_is_undeclared(): void
    {
        $this->undeclaredTree();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('slots.data.secrets');
        $this->register('production', true, base64_encode(random_bytes(32)));
    }

    public function test_staging_is_guarded_like_production_and_only_local_and_testing_are_not(): void
    {
        $this->undeclaredTree();
        $key = base64_encode(random_bytes(32));
        foreach (['staging', 'production', 'demo'] as $env) {
            try {
                $this->register($env, true, $key);
                $this->fail("{$env} must stop while a secret is undeclared");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('slots.data.secrets', $e->getMessage(), $env);
            }
        }
        foreach (['staging', 'demo'] as $env) {
            try {
                $this->register($env, true, null);
                $this->fail("{$env} with the encryption on and no key must stop");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('SECRETS_KEY', $e->getMessage(), $env);
            }
        }
        foreach (['local', 'testing'] as $env) {
            $this->register($env, true, $key);
            $this->assertTrue(true, $env);
        }
    }

    public function test_the_provider_is_registered_and_a_real_boot_in_production_is_refused(): void
    {
        $this->assertContains(SecretsServiceProvider::class, config('app.providers'));

        $php = PHP_BINARY;
        $script = base_path('artisan');
        $process = proc_open(
            [$php, $script, 'about'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            base_path(),
            ['APP_ENV' => 'production', 'SECRETS_ENCRYPT_ON_WRITE' => 'true', 'SECRETS_KEY' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'PATH' => (string) getenv('PATH'), 'SystemRoot' => (string) getenv('SystemRoot')],
        );
        $this->assertIsResource($process);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $this->assertNotSame(0, $code, 'a production boot without SECRETS_KEY and with the encryption on must not succeed');
        $this->assertStringContainsString('SECRETS_KEY', $out);
    }
}
