<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Facades\CustomNotification;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\MallService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner decision 2026-11-03: the store does not need the wallet. Without it the catalogue shows whole with no price and nothing can be bought
 * or sent; with it the purchase charges through the wallet's calls and nothing else.
 */
class StorePaymentTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        FeatureCalls::flush();
    }

    private function ware(int $price = 100): Ware
    {
        return Ware::query()->create([
            'name' => 'QA-pay-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => $price, 'expire' => 7, 'num' => 1,
        ]);
    }

    private function fakeWallet(): void
    {
        $this->beforeApplicationDestroyed(fn () => FeatureCalls::flush());
        FeatureCalls::register('wallet.coin_balance', 'mall', fn ($user) => (int) DB::table('users')->where('id', is_object($user) ? $user->id : $user)->value('coin_balance'));
        FeatureCalls::register('wallet.charge_coins', 'mall', function ($user, int $amount, string $reason, string $key, ?string $itemName = null) {
            $id = is_object($user) ? $user->id : $user;
            $taken = DB::table('users')->where('id', $id)->where('coin_balance', '>=', $amount)->decrement('coin_balance', $amount);

            return $taken ? ['balance' => (int) DB::table('users')->where('id', $id)->value('coin_balance'), 'ledger_id' => 7, 'replayed' => false] : null;
        });
        FeatureCalls::register('wallet.insufficient_response', 'mall', fn (int $required, int $available) => response()->json(['success' => false, 'required' => $required, 'available' => $available], 407));
    }

    public function test_without_the_wallet_the_catalogue_has_no_price(): void
    {
        $ware = $this->ware();
        $user = $this->makeUser(['coin_balance' => 1000]);

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $row = $this->getJson('/api/mall/wares?type=4')->assertOk()->json('data');
        $row = collect($row)->firstWhere('id', $ware->id);

        $this->assertSame($ware->id, $row['id']);
        $this->assertArrayNotHasKey('price', $row);
    }

    public function test_without_the_wallet_buy_and_send_are_refused_and_nothing_is_written(): void
    {
        $ware = $this->ware();
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $other = $this->makeUser();

        $buy = app(MallService::class)->buyWares($buyer, $ware->id, 1);
        $send = app(MallService::class)->sendWare($buyer, $ware->id, $other->id, 1);

        $this->assertSame(422, $buy->getStatusCode());
        $this->assertSame(422, $send->getStatusCode());
        $this->assertSame(__('mall::api.paymentClosed'), $buy->getData(true)['message']);
        $this->assertSame(0, Pack::query()->where('target_id', $ware->id)->count());
        $this->assertSame(1000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
    }

    public function test_with_the_wallet_the_price_shows_and_a_purchase_charges_through_its_calls(): void
    {
        $this->fakeWallet();
        $ware = $this->ware(100);
        $buyer = $this->makeUser(['coin_balance' => 1000]);

        \Laravel\Sanctum\Sanctum::actingAs($buyer);
        $row = $this->getJson('/api/mall/wares?type=4')->assertOk()->json('data');
        $row = collect($row)->firstWhere('id', $ware->id);
        $response = app(MallService::class)->buyWares($buyer, $ware->id, 2);

        $this->assertSame(100, $row['price']);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(800, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(1, Pack::query()->where('user_id', $buyer->id)->where('target_id', $ware->id)->count());
    }

    public function test_with_the_wallet_a_short_balance_is_refused_with_the_wallets_answer_and_no_pack(): void
    {
        $this->fakeWallet();
        $ware = $this->ware(100);
        $buyer = $this->makeUser(['coin_balance' => 50]);

        $response = app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $this->assertSame(407, $response->getStatusCode());
        $this->assertSame(['success' => false, 'required' => 100, 'available' => 50], $response->getData(true));
        $this->assertSame(0, Pack::query()->where('target_id', $ware->id)->count());
        $this->assertSame(50, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
    }
}
