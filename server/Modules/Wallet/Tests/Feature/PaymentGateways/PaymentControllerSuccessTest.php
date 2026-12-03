<?php

namespace Modules\Wallet\Tests\Feature\PaymentGateways;

use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/**
 * GET /payment/payment-success (PaymentController::success): the Stripe redirect
 * claims and credits through CoinHelper::applyCoinLog. A replay must answer 200
 * and credit once; an open log whose owner cannot be credited must answer 404
 * and stay open (status 0) so it can be settled once the owner exists.
 *
 * Stripe is faked at its own HTTP-client seam (ApiRequestor::setHttpClient), no network.
 */
class PaymentControllerSuccessTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs([], ['payment/payment-success']);

        Cache::flush();
        DB::table('settings')->updateOrInsert(
            ['key' => 'stripe_secret_key'],
            ['value' => 'sk_test_fixture_success', 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::flush();

        ApiRequestor::setHttpClient(new class implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile)
            {
                return [json_encode([
                    'id'             => 'cs_test_success',
                    'object'         => 'checkout.session',
                    'payment_status' => 'paid',
                    'amount_total'   => 1000,
                    'currency'       => 'usd',
                ]), 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function user(int $coinBalance = 0): User
    {
        return User::withoutEvents(fn () => User::create([
            'name'  => 'succ-' . Str::random(6),
            'email' => Str::uuid() . '@example.test',
            'uid'  => (string) random_int(1_000_000, 9_999_999),
            'coin_balance'    => $coinBalance,
        ]));
    }

    private function agency(int $type, int $coins = 100): ShippingAgency
    {
        return ShippingAgency::withoutEvents(fn () => ShippingAgency::create([
            'name' => 'succ-' . Str::random(5), 'coins' => $coins, 'type' => $type,
        ]));
    }

    private function openLog(string $ownerType, int $ownerId, int $coins = 700): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins,
            'user_id'        => $ownerId,
            'user_type'      => $ownerType,
            'method'         => 'strip',
            'donor_id'       => 0,
            'donor_type'     => 0,
            'status'         => 0,
            'trx'            => 'succ-' . Str::random(12),
            'pid'            => 'cs_test_success',
            'paid_usd'       => 10,
        ]);
    }

    private function hit(CoinLog $log)
    {
        return $this->get('/payment/payment-success?p_method=strip&trx=' . $log->trx);
    }

    public function test_user_replay_is_200_and_credits_once(): void
    {
        $user = $this->user(50);
        $log = $this->openLog(User::class, $user->id, 700);

        $this->hit($log)->assertStatus(200);
        $this->hit($log)->assertStatus(200);

        $this->assertSame(750, (int) User::find($user->id)->coin_balance);
        $this->assertSame(1, (int) $log->fresh()->status);
    }

    public function test_charge_agency_replay_is_200_and_credits_once(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->openLog(ShippingAgency::class, $agency->id, 700);

        $this->hit($log)->assertStatus(200);
        $this->hit($log)->assertStatus(200);

        $this->assertSame(800, (int) $agency->fresh()->coins);
        $this->assertSame(1, (int) $log->fresh()->status);
    }

    public function test_soft_deleted_agency_is_404_and_stays_open(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->openLog(ShippingAgency::class, $agency->id);
        $agency->delete();
        // deleting a charge agency settles what it held to the app (owner decision 2026-11-13, ShippingAgency::deleting): the coins are 0 from here, and the late payment must not bring any back
        $held = (int) ShippingAgency::withTrashed()->find($agency->id)->coins;
        $this->assertSame(0, $held);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertSame($held, (int) ShippingAgency::withTrashed()->find($agency->id)->coins);
    }

    public function test_agency_that_is_not_a_charge_agency_is_404_and_stays_open(): void
    {
        $agency = $this->agency(1, 100);
        $log = $this->openLog(ShippingAgency::class, $agency->id);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertSame(100, (int) $agency->fresh()->coins);
    }

    public function test_missing_user_is_404_and_stays_open(): void
    {
        $log = $this->openLog(User::class, 2_000_000_011);

        $this->hit($log)->assertStatus(404);

        $this->assertSame(0, (int) $log->fresh()->status);
    }
}
