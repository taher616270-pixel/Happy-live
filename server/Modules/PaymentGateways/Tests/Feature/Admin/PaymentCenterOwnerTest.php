<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The recharge centre (/admin/payment-coins), owner 2026-11-08: a closed gateway stays in the list, a gateway cannot be opened without an
 * open coin package (on the server, on every path), the last open package going away closes the gateway, and the keys and settings of
 * a gateway are on its edit form (the add-on fills the slot), not on the general settings page. Values are throwaway fixtures.
 */
class PaymentCenterOwnerTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // the module json texts are added after boot: lines the translator held before that are dropped, so this test reads them
        app('translator')->setLoaded([]);
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-center-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA CENTER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->admin = Admin::find($id);
        DB::table('settings')->whereIn('key', GatewaySecrets::KEYS)->delete();
        Cache::flush();
    }

    private function gateway(string $type = 'strip', int $status = 0): PaymentCoin
    {
        return PaymentCoin::updateOrCreate(['type' => $type, 'package_type' => 'user'], ['title' => $type, 'status' => $status]);
    }

    private function package(PaymentCoin $gateway, int $status = 1): Coin
    {
        return Coin::create(['usd' => 1, 'coin' => 1000, 'status' => $status, 'payment_gateway_id' => $gateway->id]);
    }

    private function storeStripeKeys(): void
    {
        foreach (['stripe_secret_key' => 'sk_live_FIXTURE0001', 'stripe_webhook_secret' => 'whsec_FIXTURE0002'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    public function test_a_closed_gateway_stays_in_the_list_and_the_list_opens_on_all(): void
    {
        $gateway = $this->gateway('strip', 0);
        $gateway->update(['title' => 'strip']);

        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins')->assertOk()->getContent();

        $this->assertStringContainsString('/admin/payment-coins/' . $gateway->id . '/edit', $html, 'the closed gateway is in the default list');
        $this->assertStringContainsString('Stripe', $html, 'the gateway is named, not the internal key');
    }

    public function test_the_status_scopes_still_narrow_the_list(): void
    {
        $open = $this->gateway('opay', 1);
        $closed = $this->gateway('paypal', 0);

        $active = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins?_scope_=active')->getContent();
        $this->assertStringContainsString('/admin/payment-coins/' . $open->id . '/edit', $active);
        $this->assertStringNotContainsString('/admin/payment-coins/' . $closed->id . '/edit', $active);
    }

    public function test_a_gateway_with_no_open_package_is_refused_on_the_form_path(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();

        $response = $this->actingAs($this->admin, 'admin')->putJson('/admin/payment-coins/' . $gateway->id, ['title' => $gateway->title, 'status' => 'on']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, (int) $gateway->fresh()->status);
        $this->assertStringContainsString('coins/' . $gateway->id . '/create', (string) $response->json('complete_url'), 'the refusal points at the new package form');
        $this->assertNotSame('gateway_products_missing', $response->json('message'), 'translated, not a raw key');
    }

    public function test_a_gateway_with_no_open_package_is_refused_on_the_settings_path(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();

        $this->actingAs($this->admin, 'admin')->post('/admin/app-settings/update', ['is_strip_active' => '1', 'payment_getaway_id' => $gateway->id])->assertSessionHasErrors('is_strip_active');

        $this->assertSame(0, (int) $gateway->fresh()->status);
    }

    public function test_a_closed_package_does_not_count(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();
        $this->package($gateway, 0);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/payment-coins/' . $gateway->id, ['title' => $gateway->title, 'status' => 'on'])->assertStatus(422);
        $this->assertSame(0, (int) $gateway->fresh()->status);
    }

    public function test_with_keys_and_a_package_the_gateway_opens_from_the_form_and_the_list_switch(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();
        $this->package($gateway);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/payment-coins/' . $gateway->id, ['title' => $gateway->title, 'status' => 'on'])->assertStatus(302);
        $this->assertSame(1, (int) $gateway->fresh()->status);
    }

    public function test_the_last_open_package_going_away_closes_the_gateway(): void
    {
        $gateway = $this->gateway('strip', 1);
        $first = $this->package($gateway);
        $second = $this->package($gateway);

        $first->delete();
        $this->assertSame(1, (int) $gateway->fresh()->status, 'one package is left: it stays open');

        $second->update(['status' => 0]);
        $this->assertSame(0, (int) $gateway->fresh()->status, 'the last open package was switched off: the gateway closes');
    }

    public function test_deleting_the_only_package_closes_the_gateway(): void
    {
        $gateway = $this->gateway('strip', 1);
        $only = $this->package($gateway);

        $only->delete();

        $this->assertSame(0, (int) $gateway->fresh()->status);
    }

    public function test_the_edit_form_has_the_keys_of_the_gateway_and_never_echoes_a_stored_key(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();

        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins/' . $gateway->id . '/edit')->assertOk()->getContent();

        foreach (['stripe_secret_key', 'stripe_webhook_secret', 'stripe_success_url'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, "the edit form has {$field}");
        }
        $this->assertStringNotContainsString('sk_live_FIXTURE0001', $html);
        $this->assertStringNotContainsString('whsec_FIXTURE0002', $html);
        $this->assertStringContainsString('name="is_strip_active"', $html, 'the switch is on the form');
    }

    public function test_saving_the_edit_form_stores_the_keys_and_the_gateway_then_opens(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->package($gateway);
        $keys = ['stripe_secret_key' => 'sk_live_FIXTURE0003', 'stripe_webhook_secret' => 'whsec_FIXTURE0004'];

        $this->actingAs($this->admin, 'admin')->post('/admin/app-settings/update', $keys + ['is_strip_active' => '1', 'payment_getaway_id' => $gateway->id])->assertSessionDoesntHaveErrors();

        foreach ($keys as $key => $value) {
            $this->assertSame($value, DB::table('settings')->where('key', $key)->value('value'), "{$key} is stored");
        }
        $this->assertSame(1, (int) $gateway->fresh()->status, 'the gateway opened after the keys were saved');
    }

    public function test_a_blank_box_keeps_the_stored_key(): void
    {
        $gateway = $this->gateway('strip', 0);
        $this->storeStripeKeys();

        $this->actingAs($this->admin, 'admin')->post('/admin/app-settings/update', ['stripe_secret_key' => '', 'is_strip_active' => '0', 'payment_getaway_id' => $gateway->id]);

        $this->assertSame('sk_live_FIXTURE0001', DB::table('settings')->where('key', 'stripe_secret_key')->value('value'));
    }

    public function test_the_general_settings_page_has_no_gateway_keys(): void
    {
        $this->gateway('strip', 0);
        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/settings')->getContent();

        $this->assertStringNotContainsString('paymentCredentialSettings', $html);
        foreach (['stripe_secret_key', 'paypal_client_secret', 'opay_secret_key', 'cashfree_secret_key', 'codapay_api_key', 'nowpayments_api_key'] as $key) {
            $this->assertStringNotContainsString('name="' . $key . '"', $html, "the settings page still draws {$key}");
        }
    }

    public function test_the_grid_header_and_gateway_names_are_arabic_and_the_actions_are_one_column(): void
    {
        $this->gateway('strip', 0);
        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins?locale=ar')->getContent();

        $this->assertStringContainsString('الإجراءات', $html);
        $this->assertStringNotContainsString('الإجرائات', $html);
        $this->assertStringNotContainsString('>عمليات<', $html);
        $this->assertStringNotContainsString('>Id<', $html, 'the id column is headed by the translation key, not the raw word');
    }

    public function test_the_texts_say_kouinz_never_the_metal_coins_or_points(): void
    {
        foreach (['PaymentGateways', 'PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay'] as $module) {
            foreach (glob(base_path("Modules/{$module}/Resources/lang/ar*")) ?: [] as $path) {
                $files = is_dir($path) ? glob($path . '/*.php') : [$path];
                foreach ($files as $file) {
                    $text = (string) file_get_contents($file);
                    $this->assertStringNotContainsString('العملات المعدنية', $text, $file);
                    $this->assertStringNotContainsString('نقاط', $text, $file);
                }
            }
        }
    }

    public function test_the_activation_messages_are_plain_arabic_not_colloquial(): void
    {
        $json = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/Resources/lang/ar.json')), true);
        foreach (['gateway_secrets_missing', 'gateway_settings_missing', 'gateway_products_missing', 'gateway_closed_no_products'] as $key) {
            $this->assertArrayHasKey($key, $json);
            foreach (['دي ', 'اتفعّل', 'مش ', 'لسه', 'الأول وبعدين'] as $colloquial) {
                $this->assertStringNotContainsString($colloquial, $json[$key], "{$key} is colloquial: {$colloquial}");
            }
        }
        $this->assertStringContainsString('الكوينز', $json['Coins Added'] . $json['Coins']);
    }

    public function test_every_working_charging_page_has_a_menu_item_and_the_settings_page_is_the_last(): void
    {
        $menu = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true)['slots']['panel_menu'];
        $charging = collect($menu)->firstWhere('title', 'Charging');
        $uris = array_column($charging['children'], 'uri');

        foreach (['payment-coins', 'charge-agency', 'agent-earning-withdrawal-requests', 'agency-setting-manger', 'charge_values', 'trxs', 'coin-logs-reports', 'charges-settings'] as $uri) {
            $this->assertContains($uri, $uris, "{$uri} works by its link and has no menu item");
        }
        $this->assertSame('charges-settings', end($uris), 'the settings page is the last item of its section');
    }

    public function test_the_charge_values_and_purchases_pages_have_a_real_heading_not_Title(): void
    {
        foreach (['/admin/charge_values' => 'قيم الشحن', '/admin/trxs' => 'مشتريات الكوينز'] as $url => $heading) {
            $html = (string) $this->actingAs($this->admin, 'admin')->get($url . '?locale=ar')->assertOk()->getContent();
            $this->assertStringContainsString($heading, $html, $url);
            $this->assertDoesNotMatchRegularExpression('#<h1[^>]*>s*Title#', $html, $url . ' still says Title');
        }
    }

    public function test_the_state_switch_of_the_list_is_the_kit_toggle_that_sends_status_to_the_row(): void
    {
        $gateway = $this->gateway('strip', 0);

        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins?locale=ar')->getContent();

        $this->assertStringContainsString('data-ajax-toggle', $html);
        $this->assertMatchesRegularExpression('#data-url="[^"]*/admin/payment-coins/' . $gateway->id . '"[^>]*data-method="PUT"[^>]*data-field="status"#', $html);
        $this->assertStringNotContainsString('grid-switch-status', $html, 'no vendor switch: its handles cut the Arabic words');
    }

    public function test_the_seeder_makes_a_missing_row_closed_and_never_touches_an_existing_one(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        DB::table('payment_coins')->whereIn('type', ['strip', 'paypal'])->delete();
        $kept = PaymentCoin::create(['type' => 'paypal', 'package_type' => 'user', 'title' => 'admin-title', 'photo' => 'images/admin-upload.png', 'status' => 0]);

        $this->seed(\Modules\PaymentGateways\Database\Seeders\PaymentGatewaysSeeder::class);

        $this->assertSame(0, (int) PaymentCoin::where('type', 'strip')->where('package_type', 'user')->value('status'), 'a new gateway row starts closed: it has no package');
        $this->assertSame(['admin-title', 'images/admin-upload.png', 0], [$kept->fresh()->title, $kept->fresh()->photo, (int) $kept->fresh()->status], 'a row that exists is not rewritten by a re-seed');

        PaymentCoin::where('type', 'strip')->update(['status' => 1, 'photo' => 'images/admin-upload-stripe.png']);
        $this->seed(\Modules\PaymentGateways\Database\Seeders\PaymentGatewaysSeeder::class);
        $this->assertSame(['images/admin-upload-stripe.png', 1], [PaymentCoin::where('type', 'strip')->value('photo'), (int) PaymentCoin::where('type', 'strip')->value('status')], 'an open gateway stays open and keeps its picture after a re-seed (appgo:sync runs the seeders)');
    }

    public function test_the_refusal_is_one_sentence_naming_the_missing_parts_by_their_names_with_latin_digits(): void
    {
        $this->requireFeatures('PaymentNowPayments');
        $gateway = $this->gateway('nowpayments', 0);

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            app('translator')->setLoaded([]);
            $message = (string) \Modules\PaymentGateways\Support\GatewayActivation::refusal($gateway);

            $this->assertStringContainsString(\Modules\PaymentGateways\Support\GatewayActivation::label('nowpayments_api_key'), $message, $locale);
            $this->assertStringNotContainsString('nowpayments_api_key', $message, "[{$locale}] a setting key is shown");
            $this->assertStringNotContainsString('nowpayments_ipn_secret', $message, "[{$locale}] a setting key is shown");
            $this->assertSame(1, substr_count($message, explode(':', __('gateway_activation_refused', ['items' => 'X']))[0]), "[{$locale}] the refusal sentence is repeated");
            $this->assertDoesNotMatchRegularExpression('/[\x{0660}-\x{0669}]/u', $message, "[{$locale}] Arabic-Indic digits in the message");
            $this->assertStringContainsString('1000', $message, $locale);
        }
    }

    public function test_the_list_has_no_open_but_incomplete_state(): void
    {
        $this->gateway('opay', 0);

        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins?locale=en')->getContent();

        $this->assertStringNotContainsString('Open but incomplete', $html);
        $this->assertStringContainsString(__('paymentgateways::admin.missing_prefix'), $html, 'a closed gateway still says what is missing');
    }

    public function test_the_edit_page_is_one_form_with_one_save_and_no_raw_title(): void
    {
        $this->requireFeatures('PaymentPayPal');
        $gateway = $this->gateway('paypal', 0);

        $html = (string) $this->actingAs($this->admin, 'admin')->get('/admin/payment-coins/' . $gateway->id . '/edit?locale=en')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('#<form[^>]*pjax-container#', $html) + preg_match_all('#<form[^>]*id="gatewayEditForm"#', $html), 'one form');
        $this->assertStringNotContainsString('name="title"', $html, 'the internal title is not an input');
        $this->assertStringNotContainsString('value="paypal"', $html);
        $this->assertSame(1, preg_match_all('#type="submit"#', explode('gatewayEditForm', $html, 2)[1] ?? ''), 'one Save button');
    }
}
