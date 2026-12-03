<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\SeatCards;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Tests\Support\FakesTheWallet;
use Tests\Feature\Regression\RegressionTestCase;

class SeatCardSaleThroughTheWalletCallsTest extends RegressionTestCase
{
    use FakesTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        FeatureCalls::flush();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['name' => 'mall', 'status' => 1]);
        DB::table('app_features')->updateOrInsert(['slug' => 'wallet'], ['name' => 'wallet', 'status' => 1]);
        \App\Support\FeatureSwitch::flush();
    }

    private function card(int $price = 300): Ware
    {
        return Ware::query()->create([
            'name' => 'QA-card-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 100,
            'price' => $price, 'expire' => 30, 'num' => 6,
        ]);
    }

    public function test_the_sale_takes_the_price_through_the_wallet_call_and_grants_the_card(): void
    {
        $this->fakeWallet();
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card();

        $this->assertSame(SeatCards::SOLD, app(SeatCards::class)->sell($user, $ware->id)['result']);

        $this->assertSame(700, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->count());
    }

    public function test_a_short_balance_answers_insufficient_and_grants_nothing(): void
    {
        $this->fakeWallet();
        $user = $this->makeUser(['coin_balance' => 100]);
        $ware = $this->card();

        $sale = app(SeatCards::class)->sell($user, $ware->id);

        $this->assertSame(SeatCards::NOT_ENOUGH_COINS, $sale['result']);
        $this->assertSame(300, $sale['required']);
        $this->assertSame(100, $sale['available']);
        $this->assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->count());
    }

    public function test_a_balance_that_drops_between_the_check_and_the_charge_rolls_the_card_back(): void
    {
        $this->fakeWallet();
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card();
        FeatureCalls::register('wallet.charge_coins', 'mall', fn () => null);

        $sale = app(SeatCards::class)->sell($user, $ware->id);

        $this->assertSame(SeatCards::NOT_ENOUGH_COINS, $sale['result']);
        $this->assertSame(0, Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->count());
    }

    public function test_without_the_wallet_the_card_is_not_sold(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card();

        $this->assertSame(SeatCards::NO_SUCH_PRODUCT, app(SeatCards::class)->sell($user, $ware->id)['result']);
        $this->assertSame(1000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, Pack::query()->where('user_id', $user->id)->count());
    }
}
