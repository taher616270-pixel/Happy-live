<?php

namespace Modules\PaymentGateways\Tests\Feature\Purchases;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\Wallet\Repositories\CoinLogRepository;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A charging agency buys no coins through a gateway (owner 2026-11-18: it gets them by a transfer the admin approves): its purchase is refused before a pending order
 * is built, so no log of an agency owner is ever written by buyCoins. What it still holds: the log of a user is stored by the user class.
 */
class PendingCoinLogOwnerIsStoredByKeyTest extends RegressionTestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['PaymentGateways', 'AgencyApp'];

    private int $status = 0;

    private function buy(string $packageType): array
    {
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $buyer = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        Sanctum::actingAs($buyer);

        if ($packageType === 'shipping_agency') {
            DB::table('agencies')->insert([
                'name' => 'KY-' . uniqid(), 'type' => 2, 'coins' => 0, 'is_frozen' => 0, 'app_owner_id' => $buyer->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Stripe is offered only while it has a key (StripeDriver::offered): without one the purchase stops before the log is built
        DB::table('settings')->updateOrInsert(['key' => 'stripe_secret_key'], ['value' => 'sk_live_FIXTURE0005', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();

        $paymentCoin = PaymentCoin::updateOrCreate(['type' => 'strip', 'package_type' => $packageType], ['title' => 'ky-' . uniqid(), 'status' => 1]);
        $coin = Coin::create(['usd' => 10, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $paymentCoin->id]);

        $captured = [];
        $this->mock(CoinLogRepository::class, function ($mock) use (&$captured) {
            $mock->shouldReceive('create')->zeroOrMoreTimes()->andReturnUsing(function (array $data) use (&$captured) {
                $captured = $data;
                throw new \Exception('stop after the log is built');
            });
        });

        $this->status = $this->postJson('/api/coins/buyCoins', ['coin_id' => $coin->id])->getStatusCode();
        DB::table('agencies')->where('app_owner_id', $buyer->id)->delete();

        return $captured;
    }

    public function test_a_charging_agency_package_is_refused_and_no_pending_order_is_built(): void
    {
        $captured = $this->buy('shipping_agency');

        $this->assertSame(400, $this->status, 'the gateway purchase of an agency is refused');
        $this->assertSame([], $captured, 'no pending log was built for the agency');
    }

    public function test_a_user_log_is_still_the_user_class(): void
    {
        $this->assertSame(User::class, $this->buy('user')['user_type'] ?? null);
    }
}
