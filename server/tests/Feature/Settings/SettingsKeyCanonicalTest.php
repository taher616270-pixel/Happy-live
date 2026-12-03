<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * settings.key is utf8mb4_unicode_ci, so a key spelled with an accent, a fullwidth letter, a zero-width space or
 * a trailing space is EQUAL to stripe_secret_key in MySQL while every PHP check sees another string. Any writer could update
 * the real secret's row through it. Every writer now refuses such a key, and the guards compare the key the way the
 * collation does (ASCII letters, case-folded).
 */
final class SettingsKeyCanonicalTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'stripe_secret_key';

    /** @return array<string, array{0: string}> */
    public static function lookalikes(): array
    {
        return [
            'accent' => ["stripe_secret_k\u{00E9}y"],
            'fullwidth' => ["\u{FF53}tripe_secret_key"],
            'zero-width space' => ["stripe_secret_key\u{200B}"],
            'trailing space' => ['stripe_secret_key '],
            'leading space' => [' stripe_secret_key'],
            'newline' => ["stripe_secret_key\n"],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['key' => self::SECRET], ['value' => 'sk_live_original']);
        Cache::flush();
    }

    private function stored(): string
    {
        return (string) DB::table('settings')->where('key', self::SECRET)->value('value');
    }

    /** @dataProvider lookalikes */
    public function test_settings_service_set_refuses_it_and_the_secret_is_untouched(string $key): void
    {
        try {
            (new SettingsService())->set($key, 'sk_live_attacker');
            $this->fail('accepted');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame('sk_live_original', $this->stored());
    }

    public function test_ordinary_keys_still_write(): void
    {
        (new SettingsService())->set('p9_plain.key-1', 'v');

        $this->assertSame('v', (string) DB::table('settings')->where('key', 'p9_plain.key-1')->value('value'));
    }
}
