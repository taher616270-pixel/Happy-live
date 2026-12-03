<?php

namespace Tests\Feature\Secrets;

use App\Models\Setting;
use App\Services\SettingsService;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use App\Support\SettingsGuard;
use App\Support\SettingsGuardRule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Setting::saving writes the envelope as its LAST step, the guards before it judge the clear text, the reads open it, and the cache holds the envelope.
 */
class SettingsSecretsSavingTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'qa_vault_secret_key';

    protected function setUp(): void
    {
        parent::setUp();
        SecretVault::flush();
        SecretKeys::flush();
        SettingsGuard::flush();
        config(['secrets.key' => base64_encode(random_bytes(32)), 'secrets.encrypt_on_write' => true]);
        SecretKeys::declare('qa_vault', [self::KEY, 'qa_vault_second_key']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        SecretVault::flush();
        SecretKeys::flush();
        SettingsGuard::flush();
        Cache::flush();
        parent::tearDown();
    }

    private function raw(string $key = self::KEY): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    public function test_a_declared_secret_is_written_as_an_envelope_and_read_as_the_secret(): void
    {
        Setting::create(['key' => self::KEY, 'value' => 'sk_live_the_real_one']);

        $this->assertStringStartsWith('enc:v1:', (string) $this->raw());
        $this->assertStringNotContainsString('sk_live_the_real_one', (string) $this->raw());
        $this->assertSame('sk_live_the_real_one', Setting::where('key', self::KEY)->first()->value);
        $this->assertSame('sk_live_the_real_one', Setting::where('key', self::KEY)->value('value'));
        $this->assertSame('sk_live_the_real_one', SettingsService::getSettingValue(self::KEY));
    }

    public function test_with_the_flag_off_the_value_is_written_as_it_is_and_still_read(): void
    {
        config(['secrets.encrypt_on_write' => false]);

        Setting::create(['key' => self::KEY, 'value' => 'plain-for-now']);

        $this->assertSame('plain-for-now', $this->raw());
        $this->assertSame('plain-for-now', SettingsService::getSettingValue(self::KEY));
    }

    public function test_a_key_nobody_declared_is_never_touched(): void
    {
        Setting::create(['key' => 'qa_vault_plain_setting', 'value' => 'visible']);

        $this->assertSame('visible', $this->raw('qa_vault_plain_setting'));
    }

    public function test_the_guards_see_the_clear_text_because_the_envelope_is_the_last_step(): void
    {
        $seen = new class implements SettingsGuardRule {
            public array $values = [];

            public function normalize(array $data): array
            {
                return $data;
            }

            public function refusal(array $data): ?string
            {
                return null;
            }

            public function activationRefusals(array $data): array
            {
                return [];
            }

            public function ownsKey(string $key): bool
            {
                return false;
            }

            public function keepsStoredOnBlank(string $key, mixed $value): bool
            {
                return false;
            }

            public function saving(Setting $setting): void
            {
                $this->values[] = $setting->value;
            }
        };
        SettingsGuard::register('qa_vault_spy', $seen);

        Setting::create(['key' => self::KEY, 'value' => 'clear-for-the-guard']);

        $this->assertSame(['clear-for-the-guard'], $seen->values, 'the guard judged the clear text, not the envelope');
        $this->assertStringStartsWith('enc:v1:', (string) $this->raw());
    }

    public function test_a_blank_or_placeholder_write_keeps_the_stored_secret(): void
    {
        Setting::where('key', 'pusher_secret')->delete(); // a seeded database already holds an empty row of this key
        Setting::create(['key' => 'pusher_secret', 'value' => 'pusher-real']);

        foreach (['', '   ', null, SettingsGuard::SECRET_PLACEHOLDER] as $blank) {
            $again = Setting::where('key', 'pusher_secret')->first();
            $again->value = $blank;
            $again->save();
        }

        $this->assertStringStartsWith('enc:v1:', (string) $this->raw('pusher_secret'));
        $this->assertSame('pusher-real', Setting::where('key', 'pusher_secret')->first()->value, 'the guard compared the opened original and kept it');
    }

    public function test_a_new_value_replaces_the_old_and_an_envelope_is_never_wrapped_twice(): void
    {
        $row = Setting::create(['key' => self::KEY, 'value' => 'first']);
        $firstEnvelope = $this->raw();

        $row->value = 'second';
        $row->save();
        $this->assertSame('second', Setting::where('key', self::KEY)->first()->value);
        $this->assertNotSame($firstEnvelope, $this->raw());

        $again = Setting::where('key', self::KEY)->first();
        $stored = (string) $this->raw();
        $again->value = $stored;
        $again->save();
        $this->assertSame('second', Setting::where('key', self::KEY)->first()->value, 'an envelope written back is kept, not encrypted again');
    }

    public function test_the_cache_holds_the_envelope_not_the_secret(): void
    {
        Setting::create(['key' => self::KEY, 'value' => 'cached-secret-value']);

        $this->assertSame('cached-secret-value', SettingsService::getSettingValue(self::KEY));

        $cached = Cache::get(SettingsService::settingCacheKey(self::KEY));
        $this->assertIsString($cached);
        $this->assertStringStartsWith('enc:v1:', $cached);
        $this->assertStringNotContainsString('cached-secret-value', $cached);
        $this->assertSame('cached-secret-value', SettingsService::getSettingValue(self::KEY), 'the second read comes from the cache and opens it');

        Cache::forget('all_settings');
        $all = \App\Helpers\CacheHelper::cacheSettings();
        $this->assertStringNotContainsString('cached-secret-value', serialize(Cache::get('all_settings')), 'the all-settings cache holds the stored text');
        $this->assertSame('cached-secret-value', $all->pluck('value', 'key')->get(self::KEY));
    }

    public function test_a_legacy_plain_cache_entry_is_still_read(): void
    {
        Cache::forever(SettingsService::settingCacheKey(self::KEY), 'plain-left-in-the-cache');

        $this->assertSame('plain-left-in-the-cache', SettingsService::getSettingValue(self::KEY));
    }

    public function test_an_envelope_that_does_not_open_reads_null_not_the_ciphertext(): void
    {
        Setting::create(['key' => self::KEY, 'value' => 'will-be-lost']);
        $envelope = (string) $this->raw();

        config(['secrets.key' => base64_encode(random_bytes(32))]);
        SecretVault::flush();
        Cache::flush();

        $this->assertNull(SettingsService::getSettingValue(self::KEY));
        $this->assertNull(Setting::where('key', self::KEY)->first()->value);
        $this->assertSame($envelope, $this->raw(), 'the row is left as it is');
    }

    public function test_a_cipher_copied_to_another_secret_row_does_not_open_there(): void
    {
        Setting::create(['key' => 'qa_vault_second_key', 'value' => 'known-to-the-attacker']);
        $copied = (string) $this->raw('qa_vault_second_key');
        DB::table('settings')->insert(['key' => self::KEY, 'value' => $copied, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $this->assertNull(SettingsService::getSettingValue(self::KEY));
        $this->assertNull(Setting::where('key', self::KEY)->first()->value);
        $this->assertNull(Setting::where('key', self::KEY)->value('value'));
    }

    public function test_production_without_the_key_refuses_to_write_a_secret(): void
    {
        config(['secrets.key' => null]);
        SecretVault::flush();
        $this->app['env'] = 'production';

        try {
            Setting::create(['key' => self::KEY, 'value' => 'would-be-plain']);
            $this->fail('the write must be refused, not stored in the clear');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SECRETS_KEY', $e->getMessage());
        }
        $this->assertNull($this->raw());
    }
}
