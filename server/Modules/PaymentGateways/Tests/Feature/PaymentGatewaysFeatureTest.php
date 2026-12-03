<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Features\FeatureRegistry;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\AppFeature;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Services\AppFeatureService;
use App\Support\MaintenanceExcept;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The payment gateways as a separated feature: nine modules (the feature, its seven gateways and the charge agency), one registry that
 * the add-ons fill, a switch per add-on that closes a NEW purchase and never a payment already in flight.
 */
final class PaymentGatewaysFeatureTest extends RegressionTestCase
{
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    /** slug => module folder */
    private const MODULES = [
        'payment_gateways' => 'PaymentGateways',
        'payment_stripe' => 'PaymentStripe',
        'payment_google_play' => 'PaymentGooglePlay',
        'payment_paypal' => 'PaymentPayPal',
        'payment_codapay' => 'PaymentCodapay',
        'payment_opay' => 'PaymentOpay',
        'payment_cashfree' => 'PaymentCashFree',
        'payment_nowpayments' => 'PaymentNowPayments',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    public function test_every_module_is_a_valid_signed_feature_and_every_add_on_rides_on_the_gateways(): void
    {
        // about the whole family of add-ons: judged where every one of them is installed and on
        $this->requireFeatures('PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay');
        $catalogue = FirstPartyCatalogue::default();
        $registry = FeatureRegistry::make();

        foreach (self::MODULES as $slug => $module) {
            $path = base_path("Modules/{$module}");
            $manifest = json_decode((string) file_get_contents("{$path}/feature.json"), true);

            $this->assertSame($slug, $manifest['slug']);
            $this->assertSame([], (new FeatureValidator($path, $catalogue))->validate($manifest), "{$slug} breaks the contract");
            $this->assertNull($catalogue->problem($slug, $path), "{$slug}: the signed build is not this folder (re-sign with feature:catalogue {$slug} --sign)");
            $this->assertTrue($registry->has($slug), "{$slug} is not loaded by the registry: " . json_encode($registry->failed()));
            $this->assertSame($slug, $manifest['app_switch'], 'the switch is the slug');
            $this->assertFileExists("{$path}/FEATURE.md");
            $this->assertFileExists("{$path}/CHANGELOG.md");
            $this->assertStringContainsString('## للمطورين', (string) file_get_contents("{$path}/FEATURE.md"), "{$slug}: the developer section is missing");

            if ($slug === 'payment_gateways') {
                $this->assertSame('feature', $manifest['kind']);

                continue;
            }
            $this->assertSame('addon', $manifest['kind'], $slug);
            $this->assertSame('payment_gateways', $manifest['parent'], $slug);
            $this->assertNotEmpty(preg_grep('/^payment_gateways@\^1(\.|$)/', $manifest['requires']), "{$slug} requires payment_gateways@^1");
        }
    }

    public function test_the_old_payment_module_and_the_gateway_folder_of_the_base_are_gone(): void
    {
        // about the whole family of add-ons: judged where every one of them is installed and on
        $this->requireFeatures('PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay');
        $this->assertDirectoryDoesNotExist(base_path('Modules/Payment'));
        $this->assertSame([], glob(base_path('app/PaymentGateways/*/*.php')) ?: [], 'no gateway code is left in app/PaymentGateways');
        $statuses = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        $this->assertArrayNotHasKey('Payment', $statuses);
        // PayPal and NowPayments are not sold (their driver is not offered) and the charging side is its own feature: each is listed, on or off
        $notAlwaysOn = ['PaymentPayPal', 'PaymentNowPayments'];
        foreach (self::MODULES as $module) {
            if (in_array($module, $notAlwaysOn, true)) {
                $this->assertArrayHasKey($module, $statuses, "{$module} is listed in the statuses file");

                continue;
            }
            $this->assertTrue($statuses[$module] ?? false, "{$module} is switched on");
        }
    }

    public function test_each_add_on_registers_exactly_its_own_driver_and_no_two_share_a_type(): void
    {
        $registry = app(GatewayRegistry::class);
        $drivers = $registry->all();

        // each gateway type is served by its add-on, and only while that add-on is installed and on
        $byModule = ['strip' => 'PaymentStripe', 'google_pay' => 'PaymentGooglePlay', 'paypal' => 'PaymentPayPal', 'codapay' => 'PaymentCodapay', 'opay' => 'PaymentOpay', 'cash_free' => 'PaymentCashFree', 'nowpayments' => 'PaymentNowPayments'];
        // plus the parent's own: the manual transfer of a charging agency (owner 2026-11-18), served by payment_gateways itself and starting no purchase
        $this->assertEqualsCanonicalizing(
            [...array_keys(array_filter($byModule, fn ($module) => \Nwidart\Modules\Facades\Module::isEnabled($module))), 'manual_transfer'],
            array_keys($drivers),
        );
        $this->assertSame('payment_gateways', $drivers['manual_transfer']->addon());
        $this->assertNull($drivers['manual_transfer']->begin(new \Illuminate\Http\Request(), new Coin(), new \Modules\Wallet\Entities\CoinLog(), new \App\Models\User()), 'the manual transfer starts no purchase');

        $addons = array_map(fn ($d) => $d->addon(), $drivers);
        $this->assertSame(array_values(array_unique($addons)), array_values($addons), 'one driver per add-on');
        foreach ($addons as $slug) {
            $this->assertArrayHasKey($slug, self::MODULES, "{$slug} is not one of the modules");
        }

        foreach ($drivers as $type => $driver) {
            $this->assertSame($type, $driver->type());
            foreach ($driver->requiredSecrets() as $secret) {
                $this->assertTrue(GatewaySecrets::isSecret($secret), "{$secret} (needed to open {$type}) is not a listed secret");
            }
        }
    }

    public function test_a_gateway_that_is_not_installed_takes_no_purchase_and_leaves_no_order(): void
    {
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($user);
        $pack = PaymentCoin::create(['title' => 'qa-ghost-' . uniqid(), 'type' => 'ghost_pay', 'package_type' => 'user', 'status' => 1]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $pack->id]);

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $user->id)->count(), 'no pending order for a gateway nobody serves');
    }

    public function test_a_closed_add_on_switch_stops_a_new_purchase_and_hides_the_gateway_but_never_a_callback(): void
    {
        // about the whole family of add-ons: judged where every one of them is installed and on
        $this->requireFeatures('PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay');
        $user = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($user);
        // Codapay is offered only while the settings its purchase needs are stored
        config(['codapay' => ['base_url' => 'https://codapay.test', 'api_key' => 'k', 'project_id' => 'p', 'country' => 'EG', 'pay_type' => '1', 'currency' => 'USD']]);
        $pack = PaymentCoin::updateOrCreate(['type' => 'codapay', 'package_type' => 'user'], ['title' => 'qa-switch-' . uniqid(), 'status' => 1]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $pack->id]);

        $listed = fn () => collect($this->getJson('/api/coins/payment')->json('data'))->pluck('type')->all();
        $this->assertContains('codapay', $listed(), 'open: the gateway is offered');

        AppFeature::updateOrCreate(['slug' => 'payment_codapay'], ['name' => 'Codapay', 'name_ar' => 'Codapay', 'status' => 0]);
        Cache::forget('app_feature_status_payment_codapay');
        $this->assertFalse(AppFeatureService::isEnable('payment_codapay'));

        $this->assertNotContains('codapay', $listed(), 'closed: the gateway is not offered');
        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);
        $this->assertSame(0, DB::table('coin_logs')->where('user_id', $user->id)->count(), 'closed: no new order');

        $routes = collect(Route::getRoutes()->getRoutes());
        $callback = $routes->first(fn ($r) => $r->uri() === 'api/codapay-callback');
        $this->assertNotNull($callback, 'the callback route is there');
        $this->assertNotContains('appFeatureEnable:payment_codapay', $callback->gatherMiddleware(), 'a payment in flight settles even with the switch closed');
    }

    public function test_every_start_route_is_behind_its_switch_and_every_callback_is_outside_it(): void
    {
        // about the whole family of add-ons: judged where every one of them is installed and on
        $this->requireFeatures('PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay');
        $routes = collect(Route::getRoutes()->getRoutes());
        $middleware = fn (string $uri, string $verb) => optional($routes->first(fn ($r) => $r->uri() === $uri && in_array($verb, $r->methods(), true)))->gatherMiddleware();

        $starts = [
            ['api/coins/buyCoins', 'POST', 'payment_gateways'],
            ['api/coins/payment', 'GET', 'payment_gateways'],
            ['api/stripe-pay', 'GET', 'payment_stripe'],
            ['api/google-pay-purchased', 'POST', 'payment_google_play'],
            ['paypal/create-order', 'POST', 'payment_paypal'],
            ['create-payment', 'POST', 'payment_nowpayments'],
            ['api/search/charges', 'GET', 'payment_gateways'],
            ['api/payment-gateway', 'GET', 'payment_gateways'],
        ];
        foreach ($starts as [$uri, $verb, $slug]) {
            // a start route exists only while its feature is installed and on
            if (! \Nwidart\Modules\Facades\Module::isEnabled(self::MODULES[$slug])) {
                continue;
            }
            $found = $middleware($uri, $verb);
            $this->assertNotNull($found, "{$verb} {$uri} is not routed");
            $this->assertContains("appFeatureEnable:{$slug}", $found, "{$verb} {$uri} is not behind {$slug}");
        }

        $callbacks = [
            ['api/stripe-callback', 'POST'], ['api/paypal-callback', 'POST'], ['api/codapay-callback', 'GET'],
            ['api/cashfree/webhook', 'POST'], ['api/now-payments-callback', 'POST'], ['api/payment-callback/{reference_id?}', 'GET'], ['api/payment-callback', 'POST'],
        ];
        foreach ($callbacks as [$uri, $verb]) {
            $found = $middleware($uri, $verb);
            $this->assertNotNull($found, "{$verb} {$uri} is not routed");
            $this->assertSame([], array_values(array_filter($found, fn ($m) => str_starts_with((string) $m, 'appFeatureEnable'))), "{$verb} {$uri} must stay outside every switch");
        }
    }

    public function test_the_webhooks_stay_reachable_while_a_deploy_has_the_site_in_maintenance_mode(): void
    {
        // about the whole family of add-ons: judged where every one of them is installed and on
        $this->requireFeatures('PaymentStripe', 'PaymentPayPal', 'PaymentCodapay', 'PaymentOpay', 'PaymentCashFree', 'PaymentNowPayments', 'PaymentGooglePlay');
        $paths = (new PreventRequestsDuringMaintenance($this->app))->getExcludedPaths();
        foreach (['api/stripe-callback', 'api/paypal-callback', 'api/codapay-callback', 'api/cashfree/webhook', 'api/now-payments-callback'] as $uri) {
            $this->assertContains($uri, $paths, $uri);
            $this->assertContains($uri, MaintenanceExcept::all(), "{$uri} is the add-on's to list, not the base's");
        }
        $this->assertNotContains('api/stripe-pay', $paths, 'a user route stays behind the 503');
        $this->assertNotContains('api/paypal-return/{orderId}', $paths);
    }

    public function test_a_secret_stays_a_secret_without_its_gateway_and_a_gateway_needs_its_secret_only_while_installed(): void
    {
        $this->assertTrue(GatewaySecrets::isSecret('stripe_secret_key'));
        $this->assertTrue(GatewaySecrets::isSecret('cashfree_secret_key'));

        $without = new GatewayRegistry();
        $this->app->instance(GatewayRegistry::class, $without);
        $required = GatewaySecrets::required();
        $this->assertArrayNotHasKey('strip', $required, 'no Stripe add-on, no Stripe rule');
        $this->assertArrayNotHasKey('paytabs', $required, 'a retired gateway has no activation rule');
        $this->assertTrue(GatewaySecrets::isSecret('stripe_secret_key'), 'the name of a secret is protected with or without its add-on');
    }

    public function test_the_gateway_tables_have_their_migrations_in_the_modules_and_the_base_keeps_the_rest(): void
    {
        $this->assertFileExists(base_path('Modules/PaymentGateways/Database/Migrations/2024_11_05_133241_create_payment_coins_table.php'));
        $this->assertFileExists(base_path('Modules/PaymentGateways/Database/Migrations/2023_08_03_151724_create_user_payments_table.php'));
        $this->assertFileExists(base_path('Modules/PaymentNowPayments/Database/Migrations/2025_05_01_091832_create_nowpayments_orders_table.php'));
        $this->assertFileDoesNotExist(base_path('database/migrations/2024_11_05_133241_create_payment_coins_table.php'), 'a migration lives in one place');
        // payment_gateways / user_payment_gateways stay in the base: earning_withdrawal_requests has a foreign key to payment_gateways
        $this->assertFileExists(base_path('Modules/PaymentGateways/Database/Migrations/2024_03_12_091047_create_payment_gateways_table.php'));
        // the old combined migration (user_type columns of two base tables AND package_type of payment_coins) cannot be edited once it ran: it moved with its name and bytes
        $this->assertFileExists(base_path('Modules/PaymentGateways/Database/Migrations/2025_08_13_105827_add_user_type_to_user_coin_logs_and_package_type_to_payment_coins.php'));
        $this->assertFileDoesNotExist(base_path('database/migrations/2025_08_13_105827_add_user_type_to_user_coin_logs_and_package_type_to_payment_coins.php'));
    }

    public function test_the_delivery_goes_through_the_one_coin_writer(): void
    {
        $trait = (string) file_get_contents(base_path('Modules/PaymentGateways/Traits/PaymentTrait.php'));
        $this->assertStringContainsString('CoinCredit::credit(', $trait);
        $this->assertStringNotContainsString("increment('coin_balance'", $trait, 'a balance moves by CoinCredit (one atomic UPDATE), never by increment() or a read-add-write');
        $this->assertStringNotContainsString('UserCoinLogHelper::logByType', $trait, 'the ledger line is written by CoinCredit in the same transaction');
    }
}
