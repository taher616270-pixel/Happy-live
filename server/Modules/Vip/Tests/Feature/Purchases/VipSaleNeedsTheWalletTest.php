<?php

namespace Modules\Vip\Tests\Feature\Purchases;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\Feature\Regression\RegressionTestCase;

/** The VIP takes coins only through the wallet's calls: without them the sale is closed, with them the charge is exactly the price; the admin grant needs neither the wallet nor the store. */
class VipSaleNeedsTheWalletTest extends RegressionTestCase
{
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $this->buyer = $this->makeUser(['coin_balance' => 5000, 'type_user' => 0]);
        Sanctum::actingAs($this->buyer);
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();   // the next test boots with the real registrations, not this test's stand-ins
        parent::tearDown();
    }

    private function oVip(int $price = 1000): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-WALLET-VIP', 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => $price,
            'expire' => 30, 'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function walletCalls(array &$charges): void
    {
        FeatureCalls::flush();
        $id = fn ($u) => is_object($u) ? $u->id : $u;
        FeatureCalls::register('wallet.coin_balance', 'qa', fn ($u) => (int) DB::table('users')->where('id', $id($u))->value('coin_balance'));
        FeatureCalls::register('wallet.charge_coins', 'qa', function ($u, int $amount, string $reason, string $key, ?string $name = null) use (&$charges, $id) {
            $charges[] = [$reason, $amount, $name, $key];
            $taken = DB::table('users')->where('id', $id($u))->where('coin_balance', '>=', $amount)->decrement('coin_balance', $amount);

            return $taken ? ['balance' => (int) DB::table('users')->where('id', $id($u))->value('coin_balance'), 'ledger_id' => 1, 'replayed' => false] : null;
        });
        FeatureCalls::register('wallet.insufficient_response', 'qa', fn (int $r, int $a) => response()->json(['success' => false, 'required' => $r, 'available' => $a], 407));
    }

    public function test_without_the_wallet_the_sale_is_closed_and_nothing_is_written(): void
    {
        FeatureCalls::flush();
        $vipId = $this->oVip();

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0'])->assertStatus(422);

        $this->assertSame(5000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
    }

    public function test_with_the_wallet_the_price_is_charged_once_under_the_vip_reason(): void
    {
        $charges = [];
        $this->walletCalls($charges);
        $vipId = $this->oVip(1000);

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0', 'qty' => 2])->assertStatus(201);

        $this->assertCount(1, $charges);
        $this->assertSame(['vip', 2000, 'QA-WALLET-VIP'], array_slice($charges[0], 0, 3));
        $this->assertSame(3000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
    }

    public function test_a_short_balance_answers_the_wallets_insufficient_shape_and_grants_nothing(): void
    {
        $charges = [];
        $this->walletCalls($charges);
        $vipId = $this->oVip(9000);

        $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0'])
            ->assertStatus(407)->assertJson(['required' => 9000, 'available' => 5000]);

        $this->assertSame([], $charges, 'the early gate refuses before the charge is asked');
        $this->assertSame(5000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
    }

    public function test_a_grant_without_the_wallet_still_gives_the_vip(): void
    {
        FeatureCalls::flush();
        $oVip = OVip::findOrFail($this->oVip());

        VipCommon::createUserVip($oVip, $this->buyer, 30, null, '', 1, 0, 0, 'admin');

        $this->assertSame(1, DB::table('users_vips')->where('user_id', $this->buyer->id)->count());
        $this->assertSame(5000, (int) DB::table('users')->where('id', $this->buyer->id)->value('coin_balance'));
    }
}
