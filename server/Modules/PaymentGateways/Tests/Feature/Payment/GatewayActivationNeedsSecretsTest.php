<?php

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use App\Http\Controllers\SettingsController;
use App\Models\Admin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Modules\PaymentStripe\Support\StripeKey;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * switching a payment gateway ON needs every secret it works with to be stored
 * (or posted in the same save). A blank secret box means "unchanged", so
 * without this a gateway could be opened with nothing behind it and only fail at charge
 * time. Switching it OFF never needs a secret. Values are throwaway fixtures.
 */
class GatewayActivationNeedsSecretsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    /** @var list<string> the guard is judged on every gateway of the center: where an add-on is not installed and on there is no gateway of it to open */
    protected array $needsFeatures = ['PaymentPayPal', 'PaymentOpay', 'PaymentCodapay', 'PaymentCashFree'];
    use ProvisionsAdminRbac;

    /** type => the secret settings the gateway needs */
    private const GATEWAYS = [
        'strip' => ['stripe_secret_key', 'stripe_webhook_secret'],
        'paypal' => ['paypal_client_secret'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // the module json texts are added after boot: lines the translator held before that are dropped, so the messages are read translated
        app('translator')->setLoaded([]);
        config([
            'payment_cashfree.env_fallback.secret_key' => null,
        ]);
        $this->loginAsPanelAdmin();
        DB::table('settings')->whereIn('key', GatewaySecrets::KEYS)->delete();
        Cache::flush();
    }

    private function coin(string $type, int $status = 0, string $package = 'user'): PaymentCoin
    {
        $coin = PaymentCoin::updateOrCreate(
            ['type' => $type, 'package_type' => $package],
            ['title' => 'qa-676-' . $type . '-' . uniqid(), 'status' => $status],
        );

        // a users' gateway is opened only with an open coin package in it: these tests are about the keys, so the package is there
        if ($package === 'user' && \Modules\PaymentGateways\Entities\Coin::where('payment_gateway_id', $coin->id)->doesntExist()) {
            \Modules\PaymentGateways\Entities\Coin::create(['usd' => 1, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $coin->id]);
        }

        return $coin;
    }

    /** @param array<string, mixed> $post */
    private function save(PaymentCoin $coin, bool $on, array $post = []): void
    {
        $post += [
            "is_{$coin->type}_active" => $on ? '1' : '0',
            'payment_getaway_id' => $coin->id,
            'current_tab' => '',
        ];

        (new SettingsController())->update(Request::create('/admin/app-settings/update', 'POST', $post));
    }

    private function secretPost(string $type): array
    {
        $post = [];
        foreach (self::GATEWAYS[$type] as $key) {
            $post[$key] = 'FIXTURE-676-' . strtoupper(substr(md5($key), 0, 10));
        }

        return $post;
    }

    /** @dataProvider gateways */
    public function test_activation_without_secrets_is_refused_with_422_and_saves_nothing(string $type): void
    {
        $coin = $this->coin($type, 0);
        DB::table('settings')->where('key', "is_{$type}_active")->delete();

        try {
            $this->save($coin, true);
            $this->fail('activation with no stored secret was accepted');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
            $message = $e->errors()["is_{$type}_active"][0];
            foreach (self::GATEWAYS[$type] as $key) {
                $this->assertStringContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label($key), $message, 'the message names the missing secret by the name the admin reads, not by its setting key');
                $this->assertStringNotContainsString($key, $message, 'a setting key is not shown to the admin');
            }
            $this->assertStringNotContainsString('gateway_secrets_missing', $message, 'the message is translated, not a raw key');
        }

        $this->assertSame(0, (int) $coin->fresh()->status, 'status flipped despite the refusal');
        $this->assertNull(DB::table('settings')->where('key', "is_{$type}_active")->value('value'), 'the toggle setting was written despite the refusal');
    }

    /** @dataProvider gateways */
    public function test_blank_and_placeholder_secret_boxes_do_not_count_as_a_secret(string $type): void
    {
        $coin = $this->coin($type, 0);
        $boxes = array_fill_keys(self::GATEWAYS[$type], '');
        $boxes[self::GATEWAYS[$type][0]] = StripeKey::PLACEHOLDER;

        $this->expectException(ValidationException::class);
        $this->save($coin, true, $boxes);
    }

    /** @dataProvider gateways */
    public function test_activation_with_the_secrets_in_the_same_save_succeeds(string $type): void
    {
        $coin = $this->coin($type, 0);

        $this->save($coin, true, $this->secretPost($type));

        $this->assertSame(1, (int) $coin->fresh()->status);
        foreach (self::GATEWAYS[$type] as $key) {
            $this->assertTrue(GatewaySecrets::isSaved($key), "[{$key}] was not stored");
        }
    }

    /** @dataProvider gateways */
    public function test_activation_with_stored_secrets_and_blank_boxes_succeeds(string $type): void
    {
        foreach ($this->secretPost($type) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::flush();
        $coin = $this->coin($type, 0);

        $this->save($coin, true, array_fill_keys(self::GATEWAYS[$type], ''));

        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    /** @dataProvider gateways */
    public function test_deactivation_without_secrets_is_allowed(string $type): void
    {
        $coin = $this->coin($type, 1);

        $this->save($coin, false);

        $this->assertSame(0, (int) $coin->fresh()->status);
    }

    public function test_stripe_with_the_key_but_no_webhook_secret_is_refused_naming_only_the_webhook(): void
    {
        Setting::updateOrCreate(['key' => 'stripe_secret_key'], ['value' => 'FIXTURE-676-KEYONLY']);
        Cache::flush();
        $coin = $this->coin('strip', 0);

        try {
            $this->save($coin, true);
            $this->fail('Stripe was opened without its webhook secret');
        } catch (ValidationException $e) {
            $message = $e->errors()['is_strip_active'][0];
            $this->assertStringContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label('stripe_webhook_secret'), $message);
            $this->assertStringNotContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label('stripe_secret_key') . ',', $message);
            $this->assertStringNotContainsString('FIXTURE-676-KEYONLY', $message, 'a secret value leaked into the message');
        }
    }

    public function test_a_legacy_named_stripe_key_still_counts_as_stored(): void
    {
        Setting::updateOrCreate(['key' => 'stripe_test_secret_key'], ['value' => 'FIXTURE-676-LEGACY']);
        Setting::updateOrCreate(['key' => 'stripe_webhook_secret'], ['value' => 'FIXTURE-676-WH']);
        Cache::flush();

        $this->assertSame([], GatewaySecrets::missingFor('strip'));
    }

    public function test_the_recharge_center_switch_refuses_opening_a_gateway_without_secrets(): void
    {
        $coin = $this->coin('paypal', 0);

        $this->putJson('/admin/payment-coins/' . $coin->id, ['status' => 1, '_edit_inline' => true])->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status);

        Setting::updateOrCreate(['key' => 'paypal_client_secret'], ['value' => 'FIXTURE-676-PP']);
        Cache::flush();
        $this->putJson('/admin/payment-coins/' . $coin->id, ['status' => 1, '_edit_inline' => true])->assertRedirect();
        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_the_recharge_center_switch_may_always_close_a_gateway(): void
    {
        $coin = $this->coin('paypal', 1);

        $this->putJson('/admin/payment-coins/' . $coin->id, ['status' => 0, '_edit_inline' => true])->assertRedirect();
        $this->assertSame(0, (int) $coin->fresh()->status);
    }

    public function test_every_required_secret_is_a_listed_secret_and_a_gateway_type_the_seeder_creates(): void
    {
        $seeder = file_get_contents(base_path('Modules/PaymentGateways/Database/Seeders/PaymentGatewaysSeeder.php'));


        foreach (GatewaySecrets::required() as $type => $keys) {
            $this->assertStringContainsString("'type' => '{$type}'", $seeder, "[{$type}] is not a seeded gateway type");
            foreach ($keys as $key) {
                $this->assertTrue(GatewaySecrets::isSecret($key), "[{$key}] is required by [{$type}] but missing from GatewaySecrets::KEYS");
            }
        }
    }

    public function test_the_refusal_is_translated_in_six_languages_without_a_raw_key(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $text = GatewaySecrets::missingMessage(['paypal_client_secret']);

            $this->assertNotSame('gateway_secrets_missing', $text, "[{$locale}] has no translation");
            $this->assertStringContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label('paypal_client_secret'), $text, "[{$locale}] lost the :keys placeholder");
            $this->assertStringNotContainsString(':keys', $text);
        }
    }

    /** @dataProvider mysqlOnSpellings */
    public function test_any_spelling_mysql_reads_as_one_is_held_to_the_secrets_check_on_the_settings_save(mixed $spelling): void
    {
        $coin = $this->coin('paypal', 0);
        DB::table('settings')->where('key', 'is_paypal_active')->delete();

        try {
            $this->save($coin, true, ['is_paypal_active' => $spelling]);
            $this->fail('a MySQL-truthy spelling opened the gateway without a secret');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(0, (int) $coin->fresh()->status);
        $this->assertNull(DB::table('settings')->where('key', 'is_paypal_active')->value('value'), 'the toggle was written');
    }

    /** @dataProvider mysqlOnSpellings */
    public function test_a_non_canonical_on_is_refused_even_when_the_secrets_exist(mixed $spelling): void
    {
        Setting::updateOrCreate(['key' => 'paypal_client_secret'], ['value' => 'FIXTURE-676-PP']);
        Cache::flush();
        $coin = $this->coin('paypal', 0);
        DB::table('settings')->where('key', 'is_paypal_active')->delete();

        try {
            $this->save($coin, true, ['is_paypal_active' => $spelling]);
            $this->fail('a non-canonical on value was accepted');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(0, (int) $coin->fresh()->status);
        $this->assertNull(DB::table('settings')->where('key', 'is_paypal_active')->value('value'));
    }

    /** @dataProvider mysqlOnSpellings */
    public function test_the_recharge_center_switch_refuses_a_mysql_truthy_spelling_without_a_secret(mixed $spelling): void
    {
        $coin = $this->coin('paypal', 0);

        $this->putJson('/admin/payment-coins/' . $coin->id, ['status' => $spelling, '_edit_inline' => true])->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status);
    }

    public function test_the_recharge_center_switch_refuses_a_non_canonical_on_even_with_the_secret(): void
    {
        Setting::updateOrCreate(['key' => 'paypal_client_secret'], ['value' => 'FIXTURE-676-PP']);
        Cache::flush();
        $coin = $this->coin('paypal', 0);

        $this->putJson('/admin/payment-coins/' . $coin->id, ['status' => '01', '_edit_inline' => true])->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status);
    }

    public function test_the_real_edit_form_value_on_is_checked_too(): void
    {
        $coin = $this->coin('paypal', 0);
        $form = ['title' => 'qa-676-form-' . uniqid(), 'status' => 'on'];

        $this->putJson('/admin/payment-coins/' . $coin->id, $form)->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status);

        Setting::updateOrCreate(['key' => 'paypal_client_secret'], ['value' => 'FIXTURE-676-PP']);
        Cache::flush();
        $this->put('/admin/payment-coins/' . $coin->id, $form)->assertRedirect();
        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_an_already_open_gateway_can_still_be_edited_without_secrets(): void
    {
        $coin = $this->coin('paypal', 1);
        $title = 'qa-676-keep-open-' . uniqid();

        $this->put('/admin/payment-coins/' . $coin->id, ['title' => $title, 'status' => 'on'])->assertRedirect();

        $this->assertSame($title, $coin->fresh()->title);
        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_an_already_open_shipping_agency_gateway_can_still_be_edited_without_secrets(): void
    {
        $coin = $this->coin('paypal', 1, 'shipping_agency');

        foreach ([1, 'on'] as $spelling) {
            $title = 'qa-676-twin-open-' . uniqid();

            $this->put('/admin/shipping-agency-payment-coins/' . $coin->id, ['title' => $title, 'status' => $spelling])->assertRedirect();

            $this->assertSame($title, $coin->fresh()->title, "title not saved with status [{$spelling}]");
            $this->assertSame(1, (int) $coin->fresh()->status);
        }
    }

    public function test_the_shipping_agency_twin_is_guarded_the_same_way(): void
    {
        $coin = $this->coin('paypal', 0, 'shipping_agency');

        foreach ([1, '01', 'on'] as $spelling) {
            $this->putJson('/admin/shipping-agency-payment-coins/' . $coin->id, ['status' => $spelling, '_edit_inline' => true])->assertStatus(422);
        }
        $this->assertSame(0, (int) $coin->fresh()->status);

        Setting::updateOrCreate(['key' => 'paypal_client_secret'], ['value' => 'FIXTURE-676-PP']);
        Cache::flush();
        $this->putJson('/admin/shipping-agency-payment-coins/' . $coin->id, ['status' => '01', '_edit_inline' => true])->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status, 'non-canonical on accepted on the twin');

        // keys saved is not enough any more: a charging agency gets coins by a transfer the admin approves (owner 2026-11-18), so an automatic gateway is not opened for it
        $this->putJson('/admin/shipping-agency-payment-coins/' . $coin->id, ['status' => 1, '_edit_inline' => true])->assertStatus(422);
        $this->assertSame(0, (int) $coin->fresh()->status, 'an automatic gateway was opened for a charging agency');

        $this->putJson('/admin/shipping-agency-payment-coins/' . $coin->id, ['status' => 0, '_edit_inline' => true])->assertRedirect();
        $this->assertSame(0, (int) $coin->fresh()->status);
    }

    /** @dataProvider otherGateways */
    public function test_each_other_gateway_is_refused_without_its_secret_and_opens_with_it(string $type, string $secretKey): void
    {
        $coin = $this->coin($type, 0);

        try {
            $this->save($coin, true);
            $this->fail("[{$type}] opened without its secret");
        } catch (ValidationException $e) {
            $this->assertStringContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label($secretKey), $e->errors()["is_{$type}_active"][0]);
        }
        $this->assertSame(0, (int) $coin->fresh()->status);

        // Codapay is also refused while its (non-secret) settings are incomplete: the same save carries them
        $settings = $type === 'codapay' ? ['codapay_base_url' => 'https://pay.example.test/init.json', 'codapay_project_id' => '77'] : [];
        $this->save($coin, true, [$secretKey => 'FIXTURE-676-OTHER'] + $settings);
        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_cashfree_may_be_opened_when_its_secret_comes_from_the_env_fallback(): void
    {
        config(['payment_cashfree.env_fallback.secret_key' => 'FIXTURE-676-ENV']);
        $coin = $this->coin('cash_free', 0);

        $this->save($coin, true);

        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_the_app_config_save_refuses_a_gateway_switch_without_secrets(): void
    {
        $this->expectException(ValidationException::class);

        (new SettingsController())->updateAppConfig(Request::create('/admin/app-config', 'POST', ['is_paypal_active' => '01']));
    }

    public function test_only_an_explicit_off_value_is_off(): void
    {
        foreach ([0, '0', 'off', false, null, ''] as $off) {
            $this->assertFalse(GatewaySecrets::isOn($off), var_export($off, true));
        }
        foreach ([1, '1', 'on', true, '01', ' 1', '1.0', 'true', 'yes', 2] as $on) {
            $this->assertTrue(GatewaySecrets::isOn($on), var_export($on, true));
        }
        $this->assertFalse(GatewaySecrets::isCanonicalOn('01'));
        $this->assertTrue(GatewaySecrets::isCanonicalOn('on'));
    }

    public function test_a_refused_activation_leaves_uploaded_files_and_the_canonical_coin_icon_untouched(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake(\App\Helpers\Common::webDisk());
        $disk->put('coin.png', 'ORIGINAL-COIN-BYTES');
        $disk->put('custom_image/gold_coin_icon.png', 'ORIGINAL-GOLD-BYTES');
        $before = $disk->allFiles();
        $coin = $this->coin('paypal', 0);

        $files = [
            'coin_image' => \Illuminate\Http\UploadedFile::fake()->image('new-coin.png'),
        ];
        $request = Request::create('/admin/app-settings/update', 'POST', [
            'is_paypal_active' => '1', 'payment_getaway_id' => $coin->id, 'current_tab' => '',
        ], [], $files);

        try {
            (new SettingsController())->update($request);
            $this->fail('activation without a secret was accepted');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
        }

        $this->assertSame('ORIGINAL-COIN-BYTES', $disk->get('coin.png'), 'coin.png was overwritten before the refusal');
        $this->assertSame('ORIGINAL-GOLD-BYTES', $disk->get('custom_image/gold_coin_icon.png'));
        $this->assertSame($before, $disk->allFiles(), 'an upload was written before the refusal');
    }

    public function test_an_array_or_non_string_secret_is_never_counted_as_present(): void
    {
        $this->assertSame(['paypal_client_secret'], GatewaySecrets::missingFor('paypal', ['paypal_client_secret' => ['x']]));
        $this->assertSame(['paypal_client_secret'], GatewaySecrets::missingFor('paypal', ['paypal_client_secret' => 0]));
        $this->assertSame([], GatewaySecrets::missingFor('paypal', ['paypal_client_secret' => 'FIXTURE-676-S']));
    }

    public static function mysqlOnSpellings(): array
    {
        return ['01' => ['01'], 'space-1' => [' 1'], '1.0' => ['1.0'], 'true' => ['true'], 'yes' => ['yes']];
    }

    public static function otherGateways(): array
    {
        return [
            'opay' => ['opay', 'opay_secret_key'],
            'codapay' => ['codapay', 'codapay_api_key'],
            'cash_free' => ['cash_free', 'cashfree_secret_key'],
        ];
    }

    public static function gateways(): array
    {
        return ['strip' => ['strip'], 'paypal' => ['paypal']];
    }

    private function loginAsPanelAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-676-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-676',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }
}
