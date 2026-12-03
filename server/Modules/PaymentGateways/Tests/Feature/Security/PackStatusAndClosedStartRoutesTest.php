<?php

namespace Modules\PaymentGateways\Tests\Feature\Security;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentStripe\Support\StripeKey;
use Modules\Wallet\Entities\CoinLog;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A coin pack the panel switched off (coins.status = 0) was still listed under its gateway, and OPay and CashFree were sold without their keys.
 */
class PackStatusAndClosedStartRoutesTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser(['coin_balance' => 0, 'type_user' => 0]));
    }

    private function stripePacks(array $statuses): array
    {
        // Stripe is offered only while it has a usable key
        Setting::updateOrCreate(['key' => StripeKey::SETTING], ['value' => 'sk_test_qa_pack_status']);
        Cache::forget(StripeKey::SETTING);

        $gateway = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user'], ['title' => 'strip', 'status' => 1]);
        $ids = [];
        foreach ($statuses as $name => $status) {
            $ids[$name] = Coin::create(['usd' => 5, 'coin' => 500, 'status' => $status, 'payment_gateway_id' => $gateway->id])->id;
        }

        return $ids;
    }

    private function listedPackIds(): array
    {
        $gateway = collect($this->getJson('/api/coins/payment')->assertOk()->json('data'))->firstWhere('type', 'strip');

        return collect($gateway['coins'] ?? [])->pluck('id')->all();
    }

    public function test_a_pack_that_is_switched_off_is_not_listed_under_its_gateway(): void
    {
        $ids = $this->stripePacks(['on' => 1, 'off' => 0]);

        $listed = $this->listedPackIds();

        $this->assertContains($ids['on'], $listed, 'the pack that is on is sold');
        $this->assertNotContains($ids['off'], $listed, 'a pack with status 0 is not sold');
    }

    public function test_a_pack_with_no_status_is_still_sold(): void
    {
        $ids = $this->stripePacks(['unset' => null]);

        $this->assertContains($ids['unset'], $this->listedPackIds(), 'a row that was never switched off keeps selling');
    }

    public function test_opay_and_cashfree_are_not_sold_and_leave_no_order_behind_while_their_keys_are_missing(): void
    {
        config(['nafezly-payments.OPAY_SECRET_KEY' => '', 'payment.cashfree.secret_key' => '']);

        foreach (['opay', 'cash_free'] as $type) {
            $gateway = PaymentCoin::updateOrCreate(['type' => $type, 'package_type' => 'user'], ['title' => $type, 'status' => 1]);
            $coin = Coin::create(['usd' => 5, 'coin' => 500, 'status' => 1, 'payment_gateway_id' => $gateway->id]);
            $before = CoinLog::query()->count();

            $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->assertStatus(400);

            $this->assertSame($before, CoinLog::query()->count(), "{$type} left a pending order");
        }
    }

    public function test_a_pack_is_listed_and_bought_by_the_same_rule_with_no_status_open_and_status_zero_closed(): void
    {
        $started = [];
        $driver = new class($started) extends \Modules\PaymentGateways\Support\GatewayDriver {
            public function __construct(private array &$started) {}

            public function type(): string { return 'zz_pack_rule'; }

            public function addon(): string { return 'payment_gateways'; }

            public function begin(\Illuminate\Http\Request $request, Coin $coin, \Modules\Wallet\Entities\CoinLog $order, \Illuminate\Database\Eloquent\Model $payer): mixed
            {
                $this->started[] = (int) $coin->id;

                return response()->json(['started' => true]);
            }
        };
        $this->app->make(\Modules\PaymentGateways\Services\GatewayRegistry::class)->register($driver);

        $gateway = PaymentCoin::create(['type' => 'zz_pack_rule', 'package_type' => 'user', 'title' => 'zz_pack_rule', 'status' => 1]);
        $ids = [];
        foreach (['unset' => null, 'on' => 1, 'off' => 0] as $name => $status) {
            $ids[$name] = Coin::create(['usd' => 5, 'coin' => 500, 'status' => $status, 'payment_gateway_id' => $gateway->id])->id;
        }

        $listed = collect($this->getJson('/api/coins/payment')->assertOk()->json('data'))->firstWhere('type', 'zz_pack_rule');
        $listedIds = collect($listed['coins'] ?? [])->pluck('id')->all();

        foreach (['unset' => true, 'on' => true, 'off' => false] as $name => $sold) {
            $this->assertSame($sold, in_array($ids[$name], $listedIds, true), "{$name}: the list");

            $this->postJson('/api/coins/buyCoins', ['coin_id' => $ids[$name]]);
            $this->assertSame($sold, in_array($ids[$name], $started, true), "{$name}: the purchase starts exactly when the list offers the pack");
        }
    }
}
