<?php

namespace Tests\Feature\Secrets;

use App\Features\FeatureRegistry;
use App\Providers\SecretsServiceProvider;
use App\Support\Secrets\SecretInventory;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The verdict of the secrets inventory the boot keeps (adam, review 4): it is believed only while the files it was read from are the same, a
 * refusal is never kept, a kept file that is not what the code wrote is not believed, and the registry's own refresh/cache/clear remove it.
 */
class SecretsInventoryCacheTest extends TestCase
{
    private string $tree = '';

    private string $cache = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tree = sys_get_temp_dir() . '/secrets_cache_' . bin2hex(random_bytes(5));
        $this->cache = $this->tree . '.cache.json';
        foreach (array_merge(array_keys(SecretInventory::SETTINGS), array_keys(SecretInventory::COLUMNS)) as $module) {
            mkdir($this->tree . '/' . $module, 0777, true);
        }
        SecretInventory::useModulesPath($this->tree);
        SecretInventory::useCacheFile($this->cache);
    }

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

    private function declareAll(): void
    {
        foreach (SecretInventory::SETTINGS as $module => $keys) {
            file_put_contents("{$this->tree}/{$module}/feature.json", json_encode(['slots' => ['data' => ['secrets' => ['settings' => $keys]]]]));
        }
        foreach (SecretInventory::COLUMNS as $module => $pairs) {
            $columns = array_map(fn ($p) => ['table' => explode('.', $p)[0], 'column' => explode('.', $p)[1]], $pairs);
            file_put_contents("{$this->tree}/{$module}/feature.json", json_encode(['slots' => ['data' => ['secrets' => ['columns' => $columns]]]]));
        }
    }

    private function boot(string $env = 'production'): void
    {
        $this->app['env'] = $env;
        config(['secrets.encrypt_on_write' => true, 'secrets.key' => base64_encode(random_bytes(32)), 'secrets.derive_from_app_key' => false]);
        (new SecretsServiceProvider($this->app))->register();
    }

    public function test_a_clean_verdict_is_kept_and_a_refusal_is_not(): void
    {
        try {
            $this->boot();
            $this->fail('nothing is declared: the boot refuses');
        } catch (\RuntimeException) {
            $this->assertFileDoesNotExist($this->cache, 'a refusal is never kept: the server that refuses must still run feature:clear');
        }

        $this->declareAll();
        $this->boot();
        $this->assertFileExists($this->cache, 'a clean verdict is kept');
    }

    public function test_a_feature_json_edited_after_the_verdict_was_kept_changes_the_verdict_without_feature_clear(): void
    {
        $this->declareAll();
        $this->boot();
        $this->assertSame([], SecretInventory::undeclaredCached());

        // a feature.json edited by hand / by an upgrade drops a declaration: no feature:clear is run
        file_put_contents("{$this->tree}/PaymentStripe/feature.json", json_encode(['slots' => ['data' => ['secrets' => ['settings' => ['stripe_secret_key']]]], 'name' => 'a longer file now']));

        $this->assertArrayHasKey('PaymentStripe', SecretInventory::undeclaredCached());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('slots.data.secrets');
        $this->boot();
    }

    public function test_a_feature_installed_after_the_verdict_was_kept_is_seen(): void
    {
        $this->declareAll();
        unlink("{$this->tree}/Live/feature.json");
        rmdir("{$this->tree}/Live");
        $this->boot();
        $this->assertSame([], SecretInventory::undeclaredCached(), 'a module that is not in the tree says nothing');

        // the feature is installed: its folder comes with a feature.json that declares nothing
        mkdir("{$this->tree}/Live");
        file_put_contents("{$this->tree}/Live/feature.json", json_encode(['slug' => 'live']));

        $this->assertArrayHasKey('Live', SecretInventory::undeclaredCached());
    }

    public function test_a_kept_file_that_is_not_what_the_code_wrote_is_not_believed(): void
    {
        foreach (['null', '"clean"', '123', '[]', '[1,2]', '{"fingerprint":"x","undeclared":[]}', '{"undeclared":[]}', '{"fingerprint":"' . str_repeat('0', 64) . '"}', 'not json at all'] as $garbage) {
            file_put_contents($this->cache, $garbage);

            $this->assertArrayHasKey('PaymentStripe', SecretInventory::undeclaredCached(), "believed: {$garbage}");
        }
    }

    public function test_the_registry_removes_the_verdict_when_it_refreshes_or_clears(): void
    {
        $this->declareAll();
        $this->boot();
        $this->assertFileExists($this->cache);
        FeatureRegistry::make()->refresh();
        $this->assertFileDoesNotExist($this->cache, 'install / remove / upgrade refresh the registry');

        $this->boot();
        $this->assertFileExists($this->cache);
        FeatureRegistry::make()->clear();
        $this->assertFileDoesNotExist($this->cache, 'feature:clear');

        $this->boot();
        Artisan::call('feature:clear');
        $this->assertFileDoesNotExist($this->cache);
    }

    public function test_a_feature_json_edited_to_the_same_size_with_its_mtime_put_back_is_seen(): void
    {
        $this->declareAll();
        $file = "{$this->tree}/PaymentStripe/feature.json";
        $before = (string) file_get_contents($file);
        $time = filemtime($file);
        $this->boot();
        $this->assertSame([], SecretInventory::undeclaredCached());

        // the declaration "stripe_secret_key" becomes "stripe_secret_kez": the same size, and touch puts the old time back
        $after = str_replace('stripe_secret_key', 'stripe_secret_kez', $before);
        $this->assertSame(strlen($before), strlen($after));
        $this->assertNotSame($before, $after);
        file_put_contents($file, $after);
        touch($file, $time);
        clearstatcache();
        $this->assertSame($time, filemtime($file));

        $this->assertArrayHasKey('PaymentStripe', SecretInventory::undeclaredCached(), 'the stat did not change, the content did');
    }

    public function test_only_a_clean_verdict_marked_clean_is_believed(): void
    {
        // the tree declares nothing, so the true verdict is a refusal; the kept file carries the right fingerprint of this very tree
        $fingerprint = (new \ReflectionMethod(SecretInventory::class, 'fingerprint'))->invoke(null);
        foreach ([
            ['fingerprint' => $fingerprint],
            ['fingerprint' => $fingerprint, 'undeclared' => null],
            ['fingerprint' => $fingerprint, 'undeclared' => ['PaymentStripe' => ['stripe_secret_key']]],
            ['fingerprint' => $fingerprint, 'undeclared' => 'none'],
        ] as $kept) {
            file_put_contents($this->cache, json_encode($kept));

            $this->assertArrayHasKey('PaymentStripe', SecretInventory::undeclaredCached(), 'believed: ' . json_encode($kept));
        }
    }

    public function test_staging_applies_the_same_guard_as_production(): void
    {
        foreach (['staging', 'production'] as $env) {
            try {
                $this->boot($env);
                $this->fail("{$env} must stop while a secret is undeclared");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('slots.data.secrets', $e->getMessage(), $env);
            }
        }
    }
}
