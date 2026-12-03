<?php

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\Setting;
use Modules\PaymentStripe\Support\StripeKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * `stripe_test_secret_key` is the only Stripe key slot yet is named like a test
 * key. The real name is `stripe_secret_key`; the legacy row is a read fallback.
 * A test-mode key must never be usable on production, and no API may leak a key.
 *
 * Key values here are throwaway fixtures; no assertion message prints one.
 */
class StripeKeyHardeningTest extends RegressionTestCase
{
    private const LIVE   = 'sk_live_fixture_644_a';
    private const LIVE_2 = 'sk_live_fixture_644_b';
    private const TEST   = 'sk_test_fixture_644';
    private const LEAK   = '/\b(sk|rk|pk)_(test|live)_/';

    protected function setUp(): void
    {
        parent::setUp();

        // A fresh test DB carries no stripe rows; make that the explicit start state.
        DB::table('settings')->whereIn('key', [StripeKey::SETTING, StripeKey::LEGACY_SETTING])->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        // asProduction() plays "production": the environment is given back BEFORE the base tear down, which empties registries that refuse to be
        // emptied in production (the exception left the transaction open and its row locks blocked every test after it)
        $this->app['env'] = 'testing';

        parent::tearDown();
    }

    private function setRow(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    private function asProduction(): void
    {
        $this->app['env'] = 'production';
    }

    private function buyer()
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_new_name_wins_and_legacy_is_the_fallback(): void
    {
        $this->assertNull(StripeKey::stored(), 'no row at all');

        $this->setRow(StripeKey::LEGACY_SETTING, self::LIVE);
        $this->assertSame(self::LIVE, StripeKey::stored(), 'legacy only');

        DB::table('settings')->insert(['key' => StripeKey::SETTING, 'value' => '']);
        $this->assertSame(self::LIVE, StripeKey::stored(), 'blank new falls back to legacy');

        $this->setRow(StripeKey::SETTING, self::LIVE_2);
        $this->assertSame(self::LIVE_2, StripeKey::stored(), 'new name first');
    }

    public function test_test_key_is_refused_on_production_and_logged_without_its_value(): void
    {
        $this->setRow(StripeKey::SETTING, self::TEST);
        Log::spy();
        $this->asProduction();

        $this->assertNull(StripeKey::usable());
        $this->assertFalse(StripeKey::hasKey());

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []) => ! str_contains($message . json_encode($context), self::TEST)
        )->atLeast()->once();
    }

    public function test_a_test_key_is_a_test_key_in_any_letter_case(): void
    {
        foreach (['SK_TEST_fixture_644', 'Sk_Test_fixture_644', 'RK_TEST_fixture_644', '  sk_test_fixture_644 '] as $key) {
            $this->assertTrue(StripeKey::isTestKey($key), $key);
        }

        $this->setRow(StripeKey::SETTING, 'SK_TEST_fixture_644');
        $this->asProduction();
        $this->assertNull(StripeKey::usable(), 'an upper-case test key must not reach production');
    }

    public function test_test_key_is_still_usable_outside_production_and_live_key_everywhere(): void
    {
        $this->setRow(StripeKey::SETTING, self::TEST);
        $this->assertSame(self::TEST, StripeKey::usable());

        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->asProduction();
        $this->assertSame(self::LIVE, StripeKey::usable());
    }

    public function test_session_creation_is_blocked_on_production_with_a_test_key(): void
    {
        $buyer = $this->buyer();

        $gateway = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'qa-644-' . uniqid(), 'status' => 1]);
        $coin    = Coin::create(['usd' => 10, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $gateway->id]);

        foreach ([
            'is_strip_active'       => '1',
            'stripe_currency'       => 'usd',
            'stripe_webhook_secret' => 'whsec_x',
            'stripe_success_url'    => 'https://x.test/s',
            'stripe_cancel_url'     => 'https://x.test/c',
        ] as $k => $v) {
            $this->setRow($k, $v);
        }
        $this->setRow(StripeKey::SETTING, self::TEST);
        $this->asProduction();

        $response = $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id, 'payment_method' => 'strip']);

        $response->assertStatus(400);
        $this->assertStringNotContainsString(self::TEST, $response->getContent());
        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $buyer->id)->where('status', 1)->count());
    }

    public function test_gateway_without_a_key_is_not_listed_and_with_a_key_is(): void
    {
        $this->buyer();
        $gateway = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'qa-644-' . uniqid(), 'status' => 1]);
        \Modules\PaymentGateways\Entities\Coin::create(['usd' => 1, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $gateway->id]); // a gateway with no package is not offered

        $types = fn () => collect($this->getJson('/api/coins/payment')->json('data'))->pluck('type')->all();

        $this->assertNotContains('strip', $types(), 'no key => hidden');

        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->assertContains('strip', $types(), 'key saved => listed');

        DB::table('settings')->where('key', StripeKey::SETTING)->update(['value' => '']);
        Cache::flush();
        $this->setRow(StripeKey::LEGACY_SETTING, self::LIVE);
        $this->assertContains('strip', $types(), 'legacy key => listed');

        $this->setRow(StripeKey::LEGACY_SETTING, self::TEST);
        $this->asProduction();
        $this->assertNotContains('strip', $types(), 'test key on production => hidden');
    }

    public function test_no_api_leaks_a_stripe_key(): void
    {
        $this->buyer();
        PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'qa-644-' . uniqid(), 'status' => 1]);
        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->setRow(StripeKey::LEGACY_SETTING, self::TEST);
        $this->setRow('stripe_webhook_secret', 'whsec_fixture_644');

        $bodies = [
            $this->getJson('/api/coins/payment')->getContent(),
            $this->getJson('/api/coins/list')->getContent(),
            $this->getJson('/api/config/settings')->getContent(),
            $this->postJson('/api/config/app-check', ['version' => 1, 'OS' => 'Android'])->getContent(),
            $this->postJson('/api/config/keys-values', ['keys' => [StripeKey::SETTING, StripeKey::LEGACY_SETTING, 'stripe_webhook_secret']])->getContent(),
        ];

        foreach ($bodies as $i => $body) {
            $this->assertSame(0, preg_match(self::LEAK, $body), "response #{$i} contains a Stripe key shape");
            $this->assertStringNotContainsString('whsec_fixture_644', $body);
        }
    }

    public function test_panel_form_never_echoes_the_stored_key(): void
    {
        $this->setRow(StripeKey::SETTING, self::LIVE);

        $html = view('payment_stripe::gateway_form.stripe', [
            'settings' => ['stripe_secret_key' => self::LIVE, 'stripe_test_secret_key' => self::TEST],
        ])->render();

        $this->assertSame(0, preg_match(self::LEAK, $html));
        $this->assertStringContainsString('type="password"', $html);
        $this->assertStringContainsString('name="stripe_secret_key"', $html);
    }

    public function test_posted_key_normalisation_blank_is_unchanged_and_legacy_name_is_an_alias(): void
    {
        $this->assertSame([], StripeKey::normalizePosted(['stripe_secret_key' => '']));
        $this->assertSame([], StripeKey::normalizePosted(['stripe_secret_key' => StripeKey::PLACEHOLDER]));
        $this->assertSame([], StripeKey::normalizePosted(['stripe_secret_key' => '   ']));
        $this->assertSame(['stripe_secret_key' => self::LIVE], StripeKey::normalizePosted(['stripe_test_secret_key' => ' ' . self::LIVE . ' ']));
        $this->assertSame(['stripe_currency' => 'usd'], StripeKey::normalizePosted(['stripe_currency' => 'usd', 'stripe_test_secret_key' => '']));
    }

    public function test_migration_copies_legacy_value_without_deleting_it_and_never_overwrites(): void
    {
        $migration = require base_path('Modules/PaymentGateways/Database/Migrations/2026_10_07_130000_copy_stripe_test_secret_key_to_stripe_secret_key.php');

        $migration->up(); // nothing to copy: no-op, no row invented
        $this->assertSame(0, DB::table('settings')->where('key', StripeKey::SETTING)->count());

        DB::table('settings')->insert(['key' => StripeKey::LEGACY_SETTING, 'value' => self::LIVE]);
        $migration->up();
        $migration->up(); // idempotent

        $this->assertSame(1, DB::table('settings')->where('key', StripeKey::SETTING)->count());
        $this->assertSame(self::LIVE, DB::table('settings')->where('key', StripeKey::SETTING)->value('value'));
        $this->assertSame(self::LIVE, DB::table('settings')->where('key', StripeKey::LEGACY_SETTING)->value('value'), 'legacy row kept');

        DB::table('settings')->where('key', StripeKey::SETTING)->update(['value' => self::LIVE_2]);
        $migration->up();
        $this->assertSame(self::LIVE_2, DB::table('settings')->where('key', StripeKey::SETTING)->value('value'), 'never overwritten');
    }

    public function test_no_code_path_reads_the_legacy_name_directly_or_ships_a_test_key_default(): void
    {
        $allowed = [
            realpath(base_path('Modules/PaymentStripe/Support/StripeKey.php')),
            realpath(base_path('database/seeders/data/_export/cleanup.sql')),
            // the secrets inventory lists the legacy row among the secrets Stripe keeps in `settings`: the name is there so that the row stays a
            // secret (never echoed, never wiped by a blank write), not to be read as a key
            realpath(base_path('app/Support/Secrets/SecretInventory.php')),
        ];
        $hits = [];

        foreach (['app', 'config', 'database/seeders'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile() || ! in_array($file->getExtension(), ['php', 'sql'], true) || in_array($file->getRealPath(), $allowed, true)) {
                    continue;
                }
                $src = file_get_contents($file->getRealPath());
                if (str_contains($src, 'stripe_test_secret_key') || preg_match('/[\'"](sk|rk)_test_/', $src)) {
                    $hits[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getRealPath());
                }
            }
        }

        $this->assertSame([], $hits, 'legacy name / test-key literal outside StripeKey::');
    }
    private function loginAsPanelAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-644-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-644',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');
    }

    private function saveFromPanel(array $post): void
    {
        $this->loginAsPanelAdmin();
        (new \App\Http\Controllers\SettingsController())->update(
            \Illuminate\Http\Request::create('/app-settings/update', 'POST', $post)
        );
        Cache::flush();
    }

    private function storedRow(string $key): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    public function test_panel_save_refuses_a_test_key_on_production_and_writes_nothing(): void
    {
        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->asProduction();

        $this->saveFromPanel([StripeKey::SETTING => self::TEST, 'stripe_currency' => 'zzz']);

        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING), 'old key untouched');
        $this->assertNotSame('zzz', $this->storedRow('stripe_currency'), 'nothing else on the page is written either');
    }

    public function test_panel_save_refuses_a_test_key_posted_under_the_legacy_name_on_production(): void
    {
        $this->asProduction();

        $this->saveFromPanel([StripeKey::LEGACY_SETTING => self::TEST]);

        $this->assertNull($this->storedRow(StripeKey::SETTING));
        $this->assertNull($this->storedRow(StripeKey::LEGACY_SETTING));
    }

    public function test_panel_save_stores_a_live_key_on_production_and_a_blank_box_changes_nothing(): void
    {
        $this->asProduction();

        $this->saveFromPanel([StripeKey::SETTING => self::LIVE]);
        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING));

        $this->saveFromPanel([StripeKey::SETTING => '', 'stripe_currency' => 'eur']);
        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING), 'blank box = unchanged');
        $this->assertSame('eur', $this->storedRow('stripe_currency'), 'the rest of the page still saves');
    }
    private function adminController(string $class)
    {
        $this->loginAsPanelAdmin();

        return new $class();
    }

    public function test_model_guard_refuses_a_test_key_on_production_for_any_writer(): void
    {
        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->asProduction();

        foreach ([
            fn () => Setting::updateOrCreate(['key' => StripeKey::SETTING], ['value' => self::TEST]),
            fn () => Setting::updateOrCreate(['key' => StripeKey::LEGACY_SETTING], ['value' => ' ' . self::TEST]),
            fn () => Setting::create(['key' => StripeKey::LEGACY_SETTING, 'value' => 'rk_test_fixture_644']),
        ] as $i => $write) {
            try {
                $write();
                $this->fail("writer #{$i} stored a test key on production");
            } catch (\RuntimeException $e) {
                $this->assertStringNotContainsString('_test_', $e->getMessage());
            }
        }

        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING));
        $this->assertNull($this->storedRow(StripeKey::LEGACY_SETTING));
    }

    public function test_model_guard_blank_never_wipes_an_existing_secret_but_a_first_blank_row_is_allowed(): void
    {
        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->setRow('stripe_webhook_secret', 'whsec_fixture_644');

        foreach (['', '  ', null, StripeKey::PLACEHOLDER] as $blank) {
            $this->setRow(StripeKey::SETTING, $blank);
            $this->setRow('stripe_webhook_secret', $blank);
        }

        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING));
        $this->assertSame('whsec_fixture_644', $this->storedRow('stripe_webhook_secret'));

        $this->setRow(StripeKey::LEGACY_SETTING, '');
        $this->assertSame('', $this->storedRow(StripeKey::LEGACY_SETTING), 'seeders still create blank rows');

        $this->setRow('stripe_currency', '');
        $this->assertSame('', $this->storedRow('stripe_currency'), 'ordinary settings still accept blank');
    }

    public function test_third_writer_update_app_config_cannot_store_a_test_key_or_wipe_the_key_on_production(): void
    {
        $this->setRow(StripeKey::SETTING, self::LIVE);
        $this->asProduction();
        $controller = $this->adminController(\App\Http\Controllers\SettingsController::class);

        try {
            $controller->updateAppConfig(\Illuminate\Http\Request::create('/app-config/update', 'POST', [StripeKey::SETTING => self::TEST]));
        } catch (\RuntimeException) {
            // refused by the model guard
        }
        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING), 'test key via updateAppConfig');

        $controller->updateAppConfig(\Illuminate\Http\Request::create('/app-config/update', 'POST', [StripeKey::SETTING => '']));
        $this->assertSame(self::LIVE, $this->storedRow(StripeKey::SETTING), 'blank via updateAppConfig');
    }

    public function test_success_redirect_refuses_to_verify_without_a_usable_key_and_credits_nothing(): void
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $log  = \Modules\Wallet\Entities\CoinLog::create([
            'obtained_coins' => 500, 'paid_usd' => 5, 'user_id' => $user->id, 'user_type' => \App\Models\User::class,
            'method' => 'strip', 'status' => 0, 'trx' => 'qa644-' . uniqid(), 'pid' => 'cs_fixture_644',
        ]);
        $this->setRow(StripeKey::SETTING, self::TEST);
        $this->asProduction();

        $response = (new \Modules\PaymentStripe\Http\Controllers\Web\PaymentController())->success(
            \Illuminate\Http\Request::create('/payment-success', 'GET', ['p_method' => 'strip', 'trx' => $log->trx])
        );

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(0, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, (int) $log->fresh()->status);
    }
}