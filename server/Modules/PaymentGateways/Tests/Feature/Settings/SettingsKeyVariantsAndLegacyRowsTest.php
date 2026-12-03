<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Settings;

use App\Helpers\Common;
use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySecrets;
use App\Services\SettingsService;
use App\Support\SettingsGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SEC-1: every protected key x every lookalike spelling x (row there / row absent): SettingsService::set and updateOrCreate
 * refuse, the stored value is untouched and no row appears. Old rows (a key outside the pattern, written before the guard)
 * still save; the key is judged only when it is new or renamed. A mixed-case key (stop_luckyGift) is written under the
 * spelling it is stored with.
 */
final class SettingsKeyVariantsAndLegacyRowsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return list<string> */
    private static function protectedKeys(): array
    {
        return array_values(array_unique(array_merge(
            \App\Services\Settings\SensitiveKeyGuard::protectedKeys(),
            \App\Services\Settings\SensitiveKeyGuard::spoofSensitiveKeys(),
            SettingsGuard::secretKeys(),
            GatewaySecrets::KEYS,
        )));
    }

    /** @return list<string> */
    private static function variants(string $key): array
    {
        $v = [
            "\u{FF53}" . substr($key, 1),
            $key . "\u{200B}",
            $key . ' ',
            ' ' . $key,
            $key . "\n",
        ];
        if (str_contains($key, 'e')) {
            $v[] = preg_replace('/e/', "\u{00E9}", $key, 1);
        }

        return $v;
    }

    private function rows(): int
    {
        return DB::table('settings')->count();
    }

    public function test_no_variant_of_any_protected_key_gets_through_whether_the_row_exists_or_not(): void
    {
        $attempts = 0;

        foreach ([true, false] as $present) {
            foreach (self::protectedKeys() as $key) {
                DB::table('settings')->where('key', $key)->delete();
                if ($present) {
                    DB::table('settings')->insert(['key' => $key, 'value' => 'ORIGINAL']);
                }
                Cache::flush();
                $before = $this->rows();

                foreach (self::variants($key) as $variant) {
                    foreach (['set' => fn () => (new SettingsService())->set($variant, 'EVIL'),
                        'updateOrCreate' => fn () => Setting::updateOrCreate(['key' => $variant], ['value' => 'EVIL']),
                        'firstOrCreate' => fn () => Setting::firstOrCreate(['key' => $variant], ['value' => 'EVIL'])] as $how => $write) {
                        $attempts++;
                        try {
                            $write();
                            $this->fail("{$how} accepted a lookalike of {$key}");
                        } catch (\InvalidArgumentException) {
                        }
                    }
                }

                $this->assertSame($before, $this->rows(), "a row appeared for a variant of {$key}");
                $this->assertSame($present ? 'ORIGINAL' : null, DB::table('settings')->where('key', $key)->value('value'), $key);
            }
        }

        $this->assertGreaterThan(200, $attempts, 'the sweep must really cover the keys');
    }

    public function test_an_old_row_with_a_key_outside_the_pattern_still_saves(): void
    {
        DB::table('settings')->insert(['key' => 'legacy key: x/1', 'value' => 'a']);
        Cache::flush();

        $row = Setting::query()->where('key', 'legacy key: x/1')->firstOrFail();
        $row->value = 'b';
        $row->save();
        $this->assertSame('b', DB::table('settings')->where('key', 'legacy key: x/1')->value('value'));

        Setting::updateOrCreate(['key' => 'legacy key: x/1'], ['value' => 'c']);
        (new SettingsService())->set('legacy key: x/1', 'd');
        $this->assertSame('d', DB::table('settings')->where('key', 'legacy key: x/1')->value('value'));
        $this->assertSame(1, DB::table('settings')->where('key', 'legacy key: x/1')->count());
    }

    public function test_a_new_row_or_a_rename_to_an_invalid_key_is_still_refused(): void
    {
        DB::table('settings')->insert(['key' => 'legacy key: x/1', 'value' => 'a']);

        foreach ([
            fn () => Setting::create(['key' => 'brand new key', 'value' => '1']),
            fn () => (new SettingsService())->set('brand new key', '1'),
            fn () => Setting::updateOrCreate(['key' => 'legacy key: x/1 '], ['value' => '1']),
        ] as $write) {
            try {
                $write();
                $this->fail('accepted');
            } catch (\InvalidArgumentException) {
            }
        }

        $row = Setting::query()->where('key', 'legacy key: x/1')->firstOrFail();
        $row->key = "stripe_secret_k\u{00E9}y";
        $this->expectException(\InvalidArgumentException::class);
        $row->save();
    }

    public function test_a_mixed_case_key_is_written_under_the_spelling_it_is_stored_with(): void
    {
        DB::table('settings')->insert(['key' => 'stop_luckyGift', 'value' => '0']);
        Cache::flush();

        (new SettingsService())->set('STOP_LUCKYGIFT', '1');

        $this->assertSame(['stop_luckyGift' => '1'], DB::table('settings')->where('key', 'stop_luckygift')->pluck('value', 'key')->all());
        $this->assertSame('stop_luckyGift', SettingsGuard::storedKey('stop_LUCKYgift'));
        $this->assertSame('never_stored_Key', SettingsGuard::storedKey('never_stored_Key'));
    }
}
