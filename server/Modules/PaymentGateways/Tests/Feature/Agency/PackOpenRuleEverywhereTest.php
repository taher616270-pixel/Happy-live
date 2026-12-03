<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\GatewayActivation;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * One rule for a pack on sale (a pack with no status is on sale, only status 0 is off) holds in every place that asks it: the plain list of packs
 * (`coins/list`) and the count that decides whether a gateway may stay open. The list of packs under a gateway and the purchase are pinned by
 * PackStatusAndClosedStartRoutesTest.
 */
final class PackOpenRuleEverywhereTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser(['coin_balance' => 0, 'type_user' => 0]));
    }

    private function gateway(): PaymentCoin
    {
        return PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => 'user', 'title' => 'strip'], ['status' => 1]);
    }

    public function test_the_plain_list_of_packs_holds_the_packs_with_no_status_and_those_on_and_not_those_off(): void
    {
        $gateway = $this->gateway();
        $unset = Coin::create(['usd' => 1, 'coin' => 100, 'status' => null, 'payment_gateway_id' => $gateway->id])->id;
        $on = Coin::create(['usd' => 2, 'coin' => 200, 'status' => 1, 'payment_gateway_id' => $gateway->id])->id;
        $off = Coin::create(['usd' => 3, 'coin' => 300, 'status' => 0, 'payment_gateway_id' => $gateway->id])->id;

        $ids = collect($this->getJson('/api/coins/list')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($unset, $ids, 'a pack with no status is on sale');
        $this->assertContains($on, $ids);
        $this->assertNotContains($off, $ids, 'a pack that is off is not in the list');
    }

    public function test_the_count_of_open_packs_counts_a_pack_with_no_status_and_not_one_that_is_off(): void
    {
        $gateway = $this->gateway();
        Coin::create(['usd' => 1, 'coin' => 100, 'status' => 0, 'payment_gateway_id' => $gateway->id]);
        $this->assertSame(0, GatewayActivation::openPackages((int) $gateway->id), 'a pack that is off is not open');

        Coin::create(['usd' => 2, 'coin' => 200, 'status' => null, 'payment_gateway_id' => $gateway->id]);
        $this->assertSame(1, GatewayActivation::openPackages((int) $gateway->id), 'a pack with no status is open');
    }

    public function test_a_gateway_whose_only_pack_is_switched_off_is_closed(): void
    {
        $gateway = $this->gateway();
        $pack = Coin::create(['usd' => 1, 'coin' => 100, 'status' => 1, 'payment_gateway_id' => $gateway->id]);
        $this->assertSame(1, (int) $gateway->fresh()->status);

        $pack->update(['status' => 0]);

        $this->assertSame(0, (int) $gateway->fresh()->status, 'a gateway with no open pack is closed');
    }
}
