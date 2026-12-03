<?php

namespace Tests\Feature\Secrets;

use App\Models\Setting;
use App\Providers\SecretsServiceProvider;
use App\Services\SettingsService;
use App\Support\Secrets\SecretInventory;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The second review of phase 1 (adam, 11-09): an envelope is never text, the derived key is not for production, production encrypts only when every secret is declared. */
class SecretsReview2Test extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'qa_two_secret_key';

    private string $tree = '';

    protected function setUp(): void
    {
        parent::setUp();
        SecretVault::flush();
        SecretKeys::flush();
        SecretInventory::useCacheFile(sys_get_temp_dir() . '/secrets_review2_' . bin2hex(random_bytes(5)) . '.json');
        config(['secrets.key' => base64_encode(random_bytes(32)), 'secrets.encrypt_on_write' => true, 'secrets.derive_from_app_key' => false]);
        SecretKeys::declare('qa_two', [self::KEY]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        SecretInventory::useModulesPath(null);
        SecretInventory::clearCache();
        SecretInventory::useCacheFile(null);
        SecretVault::flush();
        SecretKeys::flush();
        Cache::flush();
        $path = storage_path('app/secrets-undo/secrets-undo-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) DB::connection()->getDatabaseName()) . '.jsonl');
        if (is_file($path)) {
            unlink($path);
        }
        if ($this->tree !== '' && is_dir($this->tree)) {
            foreach (glob($this->tree . '/*/feature.json') ?: [] as $f) {
                unlink($f);
            }
            foreach (glob($this->tree . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                rmdir($d);
            }
            rmdir($this->tree);
        }
        parent::tearDown();
    }

    /** a Modules folder holding every module of the inventory, declared or not */
    private function inventoryTree(bool $declared): void
    {
        $this->tree = sys_get_temp_dir() . '/secrets_tree_' . bin2hex(random_bytes(5));
        foreach (SecretInventory::SETTINGS as $module => $keys) {
            mkdir($this->tree . '/' . $module, 0777, true);
            if ($declared) {
                file_put_contents($this->tree . '/' . $module . '/feature.json', json_encode(['slots' => ['data' => ['secrets' => ['settings' => $keys]]]]));
            }
        }
        foreach (SecretInventory::COLUMNS as $module => $pairs) {
            mkdir($this->tree . '/' . $module, 0777, true);
            if ($declared) {
                $columns = array_map(fn ($p) => ['table' => explode('.', $p)[0], 'column' => explode('.', $p)[1]], $pairs);
                file_put_contents($this->tree . '/' . $module . '/feature.json', json_encode(['slots' => ['data' => ['secrets' => ['columns' => $columns]]]]));
            }
        }
        SecretInventory::useModulesPath($this->tree);
    }

    public function test_an_envelope_is_never_handed_back_as_the_secret_when_its_key_is_not_declared(): void
    {
        Setting::create(['key' => self::KEY, 'value' => 'the-real-secret']);
        $envelope = (string) DB::table('settings')->where('key', self::KEY)->value('value');

        // the provider has not run yet / the module is switched off: the key is not declared at the moment of the read
        SecretKeys::flush();
        Cache::flush();

        $this->assertNotSame($envelope, SecretVault::reveal(self::KEY, $envelope));
        $this->assertSame('the-real-secret', SecretVault::reveal(self::KEY, $envelope), 'it opens with the name of its row');
        $this->assertSame('the-real-secret', SettingsService::getSettingValue(self::KEY));
        $this->assertSame('the-real-secret', Setting::where('key', self::KEY)->first()->value);
        $this->assertNull(SecretVault::reveal('qa_two_another_key', $envelope), 'under another name it does not open, and it is not text');
        $this->assertNull(SecretVault::reveal(self::KEY, 'enc:v1:' . str_repeat('x', 40)), 'a cipher that does not open reads null');

        DB::table('settings')->insert(['key' => 'qa_two_moved', 'value' => $envelope, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->assertNull(SettingsService::getSettingValue('qa_two_moved'), 'a moved cipher is null with the key undeclared too');
        $this->assertNull(Setting::where('key', 'qa_two_moved')->first()->value);
    }

    public function test_the_derived_key_is_for_local_and_testing_only(): void
    {
        config(['secrets.key' => null, 'secrets.derive_from_app_key' => true]);
        foreach (['local', 'testing'] as $env) {
            $this->app['env'] = $env;
            SecretVault::flush();
            $this->assertSame('x', SecretVault::decrypt(self::KEY, SecretVault::encrypt(self::KEY, 'x')), $env);
        }

        $this->app['env'] = 'production';
        SecretVault::flush();
        $this->expectException(\RuntimeException::class);
        SecretVault::encrypt(self::KEY, 'x');
    }

    public function test_the_boot_refuses_the_derived_key_in_production_with_or_without_the_encryption(): void
    {
        $this->app['env'] = 'production';
        config(['secrets.derive_from_app_key' => true, 'secrets.encrypt_on_write' => false, 'secrets.key' => base64_encode(random_bytes(32))]);

        try {
            (new SecretsServiceProvider($this->app))->register();
            $this->fail('production with SECRETS_DERIVE_FROM_APP_KEY on does not start');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SECRETS_DERIVE_FROM_APP_KEY', $e->getMessage());
        }

        config(['secrets.derive_from_app_key' => false]);
        (new SecretsServiceProvider($this->app))->register();
        $this->assertTrue(true, 'without the flag it starts');
    }

    public function test_production_does_not_turn_the_encryption_on_while_a_secret_of_the_inventory_is_undeclared(): void
    {
        $this->app['env'] = 'production';
        config(['secrets.encrypt_on_write' => true, 'secrets.key' => base64_encode(random_bytes(32)), 'secrets.derive_from_app_key' => false]);

        $this->inventoryTree(false);
        try {
            (new SecretsServiceProvider($this->app))->register();
            $this->fail('the boot must refuse: the secrets of the inventory are not declared');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('PaymentStripe', $e->getMessage());
            $this->assertStringContainsString('slots.data.secrets', $e->getMessage());
        }

        foreach (glob($this->tree . '/*/feature.json') ?: [] as $f) {
            unlink($f);
        }
        foreach (glob($this->tree . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            rmdir($d);
        }
        rmdir($this->tree);
        SecretInventory::clearCache();
        $this->inventoryTree(true);
        $this->assertSame([], SecretInventory::undeclared(), 'the helper declares the whole inventory');
        (new SecretsServiceProvider($this->app))->register();
        $this->assertTrue(true, 'with every secret declared production may turn it on');
    }

    public function test_apply_in_production_refuses_while_a_secret_of_the_inventory_is_undeclared(): void
    {
        config(['secrets.encrypt_on_write' => false]);
        DB::table('settings')->insert(['key' => self::KEY, 'value' => 'plain-two', 'created_at' => now(), 'updated_at' => now()]);
        $this->inventoryTree(false);

        // staging and any other name that is not local or testing is a real server too
        foreach (['production', 'staging', 'demo'] as $env) {
            $this->app['env'] = $env;

            $code = Artisan::call('secrets:encrypt', ['--apply' => true, '--expect' => '1', '--db' => (string) DB::connection()->getDatabaseName()]);

            $this->assertSame(1, $code, $env);
            $this->assertStringContainsString('slots.data.secrets', Artisan::output(), $env);
            $this->assertSame('plain-two', DB::table('settings')->where('key', self::KEY)->value('value'), $env);
        }
    }

    public function test_the_provider_alone_refuses_production_with_the_derived_key_flag(): void
    {
        $this->app['env'] = 'production';
        config(['secrets.derive_from_app_key' => true, 'secrets.key' => null, 'secrets.encrypt_on_write' => false]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SECRETS_DERIVE_FROM_APP_KEY');
        (new SecretsServiceProvider($this->app))->register();
    }
}
