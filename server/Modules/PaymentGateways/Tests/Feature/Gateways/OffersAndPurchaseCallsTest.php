<?php

namespace Modules\PaymentGateways\Tests\Feature\Gateways;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Database\Seeders\PaymentGatewaysSeeder;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Modules\PaymentGateways\Support\GatewayDriver;
use Tests\TestCase;

/**
 * What the buyer is offered is only what can be sold (a gateway with no installed driver is not offered, an open one is), the purchase of
 * a package type the account cannot buy answers 404 and writes no order, the settings tab draws no card for a gateway that has no driver,
 * the seeder creates only the live gateways, and the purchases are answered as plain numbers to the finance cards.
 */
class OffersAndPurchaseCallsTest extends TestCase
{
    use DatabaseTransactions;

    private function package(string $type, string $packageType = 'user', int $status = 1): array
    {
        $gateway = PaymentCoin::create(['type' => $type, 'package_type' => $packageType, 'title' => $type . '-' . uniqid(), 'status' => $status]);
        $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gateway->id]);

        return [$gateway, $coin];
    }

    private function registerOpenDriver(string $type): void
    {
        $driver = new class($type) extends GatewayDriver {
            public function __construct(private string $kind) {}

            public function type(): string { return $this->kind; }

            public function addon(): string { return 'payment_gateways'; }
        };
        $this->app->make(GatewayRegistry::class)->register($driver);
    }

    private function buyer(): User
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $user = User::factory()->create(['coin_balance' => 0]);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_the_offer_lists_only_gateways_that_have_a_driver(): void
    {
        $this->buyer();
        $this->package('zz_nodriver');
        $this->package('zz_driver');
        $this->registerOpenDriver('zz_driver');

        $types = collect($this->getJson('/api/coins/payment')->assertOk()->json('data'))->pluck('type')->all();

        $this->assertContains('zz_driver', $types, 'an installed, open gateway is offered');
        $this->assertNotContains('zz_nodriver', $types, 'a row whose gateway nobody installed is not offered (the tap would end in "un supported payment gateway")');
    }

    public function test_a_package_of_a_charging_agency_is_not_sold_by_any_gateway_and_writes_no_order(): void
    {
        $user = $this->buyer();
        [, $coin] = $this->package('zz_agency_only', 'shipping_agency');
        $this->registerOpenDriver('zz_agency_only');
        $before = DB::table('coin_logs')->where('user_id', $user->id)->count();

        // a charging agency gets coins by a transfer the admin approves (owner 2026-11-18), never by a gateway on its own: the same refusal whatever the account is
        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame($before, DB::table('coin_logs')->where('user_id', $user->id)->count(), 'no pending order is left behind');
    }

    public function test_a_frozen_or_an_active_charging_agency_alike_buys_no_balance_through_a_gateway(): void
    {
        $user = $this->buyer();
        ShippingAgency::forceCreate(array_merge(['name' => 'QA frozen', 'app_owner_id' => $user->id, 'status' => 1, 'coins' => 0, 'is_frozen' => 1], Schema::hasColumn('agencies', 'type') ? ['type' => 2] : []));
        [, $coin] = $this->package('zz_agency_frozen', 'shipping_agency');
        $this->registerOpenDriver('zz_agency_frozen');
        $before = DB::table('coin_logs')->count();

        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);
        DB::table('agencies')->where('app_owner_id', $user->id)->update(['is_frozen' => 0]);
        $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

        $this->assertSame($before, DB::table('coin_logs')->count(), 'no pending order is left behind');
    }

    public function test_the_edit_page_has_no_settings_card_for_a_gateway_without_a_driver(): void
    {
        [$cardless] = $this->package('zz_cardless');
        [$carded] = $this->package('zz_carded');
        $this->registerOpenDriver('zz_carded');

        $screen = new \Modules\PaymentGateways\Admin\Controllers\PaymentCoinController();
        $card = new \ReflectionMethod($screen, 'gatewaySettingsCard');
        $card->setAccessible(true);

        $this->assertSame('', $card->invoke($screen, PaymentCoin::where('type', 'zz_cardless')->first()), 'a gateway with no driver has nothing behind a card');
        $html = $card->invoke($screen, PaymentCoin::where('type', 'zz_carded')->first())->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        $this->assertStringContainsString('name="is_zz_carded_active"', $html);
    }

    public function test_the_seeder_creates_only_the_live_gateways(): void
    {
        $this->seed(PaymentGatewaysSeeder::class);

        $live = ['strip', 'opay', 'cash_free', 'paypal', 'google_pay', 'codapay', 'nowpayments'];
        $this->assertSame([], PaymentCoin::whereNotIn('type', $live)->pluck('type')->all());
        $this->assertGreaterThan(0, PaymentCoin::where('type', 'strip')->count(), 'the live gateways are still seeded');
    }

    public function test_the_purchases_are_answered_as_plain_numbers_and_arrays(): void
    {
        $user = User::factory()->create();
        [$gateway, $coin] = $this->package('zz_calls');
        $now = now();
        foreach ([[1, 500], [1, 300], [2, 400], [0, 900]] as [$status, $coins]) {
            DB::table('coin_logs')->insert([
                'user_id' => $user->id, 'method' => 'zz_calls', 'status' => $status, 'paid_usd' => 1, 'obtained_coins' => $coins,
                'trx' => (string) random_int(1000000000, 9999999999) . $status, 'coin_id' => $coin->id, 'user_type' => User::class,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->assertTrue(FeatureCalls::has('payments.purchased_coins_total'));
        $from = Carbon::now()->startOfDay();
        $to = Carbon::now()->endOfDay();

        $everyone = FeatureCalls::call('payments.purchased_coins_total', -1, $from, $to);
        $this->assertGreaterThanOrEqual(800, $everyone, 'completed purchases only');

        $mine = FeatureCalls::call('payments.purchased_coins_total', -1, $from, $to, fn ($q) => $q->where('id', $user->id));
        $this->assertSame(800.0, $mine);
        $nobody = FeatureCalls::call('payments.purchased_coins_total', -1, $from, $to, fn ($q) => $q->where('id', 0));
        $this->assertSame(0.0, $nobody);

        $recent = FeatureCalls::call('payments.recent_purchases', [], fn ($q) => $q->where('id', $user->id), 6);
        $this->assertCount(2, $recent, 'only completed rows');
        $this->assertSame($gateway->title, $recent[0]['gateway']);
        $this->assertSame(['id', 'gateway', 'amount', 'status', 'date'], array_keys($recent[0]));
        $this->assertContainsOnly('scalar', array_map(fn ($r) => $r['id'], $recent));
    }
}
