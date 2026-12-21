<?php

namespace Tests\Feature\Secrets;

use App\Models\Setting;
use App\Providers\SecretsServiceProvider;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use App\Support\SettingsGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The review of phase 1 (adam, 11-09): every hole he proved is shut here, each with the shape that opened it. */
class SecretsReviewFixesTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 'qa_fix_secret_a';

    private const B = 'qa_fix_secret_b';

    protected function setUp(): void
    {
        parent::setUp();
        SecretVault::flush();
        SecretKeys::flush();
        SettingsGuard::flush();
        config(['secrets.key' => base64_encode(random_bytes(32)), 'secrets.encrypt_on_write' => true]);
        SettingsGuard::secrets('qa_fix', [self::A, self::B]); // the guard keeps a stored secret on a blank write, and the vault list gets the keys too
        Cache::flush();
    }

    protected function tearDown(): void
    {
        SecretVault::flush();
        SecretKeys::flush();
        SettingsGuard::flush();
        Cache::flush();
        $path = storage_path('app/secrets-undo/secrets-undo-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) DB::connection()->getDatabaseName()) . '.jsonl');
        if (is_file($path)) {
            unlink($path);
        }
        parent::tearDown();
    }

    private function raw(string $key): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    private function undoPath(): string
    {
        return storage_path('app/secrets-undo/secrets-undo-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) DB::connection()->getDatabaseName()) . '.jsonl');
    }

    public function test_the_undo_log_never_holds_a_clear_value(): void
    {
        config(['secrets.encrypt_on_write' => false]);
        DB::table('settings')->insert(['key' => self::A, 'value' => 'plain-undo-secret', 'created_at' => now(), 'updated_at' => now()]);

        Artisan::call('secrets:encrypt', ['--apply' => true, '--expect' => '1', '--db' => (string) DB::connection()->getDatabaseName()]);

        $content = (string) file_get_contents($this->undoPath());
        $line = json_decode(trim($content), true);
        $this->assertStringNotContainsString('plain-undo-secret', $content);
        $this->assertSame(['at', 'envelope', 'id', 'key'], collect(array_keys($line))->sort()->values()->all());
        $this->assertSame('plain-undo-secret', SecretVault::decrypt(self::A, $line['envelope']), 'the envelope in the log opens to the value that was there');
        $this->assertSame($line['envelope'], $this->raw(self::A));
    }

    public function test_pluck_and_select_do_not_open_a_cipher_moved_from_another_row(): void
    {
        $a = Setting::create(['key' => self::A, 'value' => 'secret-of-a']);
        DB::table('settings')->insert(['key' => self::B, 'value' => $this->raw(self::A), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('secret-of-a', Setting::where('key', self::A)->pluck('value')->first());
        $this->assertNull(Setting::where('key', self::B)->pluck('value')->first(), 'pluck(value): the name is checked');
        $this->assertNull(Setting::where('key', self::B)->select('value')->first()->value, 'select(value): no name, no opening');
        $this->assertNull(Setting::where('key', self::B)->first()->value);
        $this->assertSame('secret-of-a', Setting::pluck('value', 'key')->get(self::A));
        $this->assertNull(Setting::pluck('value', 'key')->get(self::B));
        $this->assertNotNull($a);
    }

    public function test_an_unchanged_envelope_is_not_downgraded_to_plain_text_when_the_flag_is_off(): void
    {
        Setting::create(['key' => self::A, 'value' => 'kept-sealed']);
        $envelope = $this->raw(self::A);
        config(['secrets.encrypt_on_write' => false]);

        foreach (['', '   ', null, SettingsGuard::SECRET_PLACEHOLDER] as $blank) {
            $row = Setting::where('key', self::A)->first();
            $row->value = $blank;
            $row->save();
        }

        $this->assertSame($envelope, $this->raw(self::A), 'a blank save keeps the stored envelope as it is');
        $this->assertSame('kept-sealed', Setting::where('key', self::A)->first()->value);
    }

    public function test_a_value_that_starts_with_the_envelope_prefix_is_never_taken_as_an_envelope(): void
    {
        // a panel user types it into a secret box
        $row = Setting::create(['key' => self::A, 'value' => 'enc:v1:typed-by-a-user']);
        $this->assertNotSame('enc:v1:typed-by-a-user', $this->raw(self::A), 'it is encrypted as text, not stored as an envelope');
        $this->assertSame('enc:v1:typed-by-a-user', Setting::where('key', self::A)->first()->value, 'and it reads back as typed');

        config(['secrets.encrypt_on_write' => false]);
        try {
            Setting::create(['key' => self::B, 'value' => 'enc:v1:typed-by-a-user']);
            $this->fail('with the encryption off it is refused, not stored');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('enc:v1:', $e->getMessage());
        }

        // a value with the prefix that is no envelope of its row reads null, whatever the key is: never text
        DB::table('settings')->insert(['key' => 'qa_fix_not_secret', 'value' => 'enc:v1:just-a-title', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(Setting::where('key', 'qa_fix_not_secret')->first()->value);
        $this->assertNull(\App\Services\SettingsService::getSettingValue('qa_fix_not_secret'));
        $this->assertNotNull($row);
    }

    public function test_without_a_secrets_key_nothing_is_encrypted_unless_the_derived_key_is_asked_for(): void
    {
        config(['secrets.key' => null, 'secrets.derive_from_app_key' => false]);
        SecretVault::flush();

        try {
            SecretVault::encrypt(self::A, 'x');
            $this->fail('no key, no encryption, in any environment');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SECRETS_KEY', $e->getMessage());
        }

        DB::table('settings')->insert(['key' => self::A, 'value' => 'plain', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, Artisan::call('secrets:encrypt', ['--apply' => true, '--expect' => '1', '--db' => (string) DB::connection()->getDatabaseName()]));
        $this->assertSame('plain', $this->raw(self::A));

        config(['secrets.derive_from_app_key' => true]);
        SecretVault::flush();
        $this->assertSame('x', SecretVault::decrypt(self::A, SecretVault::encrypt(self::A, 'x')), 'asked for explicitly, the derived key works');
    }

    public function test_the_guards_see_the_clear_text_in_the_attribute_itself(): void
    {
        $seen = new class implements \App\Support\SettingsGuardRule {
            public array $raw = [];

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
                $this->raw[] = $setting->getAttributes()['value'];
            }
        };
        SettingsGuard::register('qa_fix_spy', $seen);

        Setting::create(['key' => self::A, 'value' => 'clear-in-the-attribute']);

        $this->assertSame(['clear-in-the-attribute'], $seen->raw, 'the stored attribute was still clear when the guards ran');
    }

    public function test_a_row_changed_to_a_different_case_or_padding_is_not_overwritten(): void
    {
        config(['secrets.encrypt_on_write' => false]);
        $id = (int) DB::table('settings')->insertGetId(['key' => self::A, 'value' => 'secret-value', 'created_at' => now(), 'updated_at' => now()]);
        $done = false;
        DB::listen(function ($query) use (&$done, $id): void {
            if (! $done && str_contains($query->sql, 'order by `id`')) {
                $done = true;
                // the collation is case- and padding-insensitive: "=" would match this and overwrite it
                DB::table('settings')->where('id', $id)->update(['value' => 'SECRET-VALUE   ']);
            }
        });

        $code = Artisan::call('secrets:encrypt', ['--apply' => true, '--expect' => '1', '--db' => (string) DB::connection()->getDatabaseName()]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('cas-lost=1', Artisan::output());
        $this->assertSame('SECRET-VALUE   ', $this->raw(self::A));
    }

    public function test_the_boot_refuses_a_key_that_is_not_32_bytes(): void
    {
        foreach (['not-base64-at-all!!', base64_encode('too short'), base64_encode(random_bytes(31))] as $bad) {
            config(['secrets.key' => $bad]);
            try {
                (new SecretsServiceProvider($this->app))->register();
                $this->fail('a key of the wrong length must stop the boot: ' . $bad);
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('SECRETS_KEY', $e->getMessage());
            }
        }

        config(['secrets.key' => base64_encode(random_bytes(32))]);
        (new SecretsServiceProvider($this->app))->register();
        config(['secrets.key' => null]);
        (new SecretsServiceProvider($this->app))->register();
        $this->assertTrue(true, 'a good key, and none (not in production), start');
    }
}
