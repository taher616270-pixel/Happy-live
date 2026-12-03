<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Traits\PaymentTrait;
use Modules\VoiceRooms\Services\RoomEarningsToCoins;
use Modules\Wallet\Support\ConvertRates;
use Modules\Wallet\Support\Recharge\RechargeCommission;

/**
 * Owner 11-16: the inviter's commission is paid on REAL MONEY only. Every place that tells the commission port about a charge names where the coins
 * came from, and a spy in the port's place records exactly what each real code path handed it:
 *
 *   pays    - a payment gateway (makePayment), a purchase from a shipping agency (processUserCharge)
 *   no pay  - admin coins (UsersChargeAction), dollars of earnings turned into coins (chargeTo), a room's earnings turned into coins
 *             (RoomEarningsToCoins), and the two agency-app transfers (coins already held, dollars of earnings: ChargeController)
 *
 * Whether a named source pays is the invitation feature's own allowlist (InvitationCommissionPaysOnRealMoneyOnlyTest).
 */
class RechargeCommissionSourcesTest extends AgencyRegressionTestCase
{
    /** @var object{calls: array<int, array>} */
    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->spy = new class implements RechargeCommission {
            public array $calls = [];

            public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
            {
                $this->calls[] = [$userId, (int) $amount, $chargeId > 0, $source];
            }

            public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
            {
                $this->book($userId, $amount, $chargeId, $source);
            }
        };
        $this->app->instance(RechargeCommission::class, $this->spy);
    }

    // ---------------------------------------------------------------- pays: a payment gateway

    public function test_a_gateway_payment_names_the_gateway_as_its_source_once_per_order(): void
    {
        if (! Schema::hasTable('coin_logs') || ! Schema::hasTable('payment_gateways')) {
            $this->markTestSkipped('gateway tables missing in the test DB.');
        }
        $payment = new class {
            use PaymentTrait;
        };
        $user = $this->makeUser(['coin_balance' => 0]);
        $gateway = (int) DB::table('payment_gateways')->insertGetId(['title' => 'QA gw ' . Str::random(6), 'photo' => 'qa/g.png', 'created_at' => now(), 'updated_at' => now()]);
        $coin = Coin::create(['coin' => 3000, 'usd' => 6, 'payment_gateway_id' => $gateway]);
        $order = 'gw-ref-' . Str::random(12);

        $first = $payment->makePayment($order, $coin->id, $user->id, 'google_pay');
        $second = $payment->makePayment($order, $coin->id, $user->id, 'google_pay');

        $this->assertNotFalse($first);
        $this->assertFalse($second, 'the same order delivered twice credits nothing');
        $this->assertSame([[$user->id, 3000, false, RechargeCommission::SOURCE_GATEWAY]], $this->spy->calls, 'one commission call, for the coins paid for');
    }

    // ---------------------------------------------------------------- pays: a purchase from a shipping agency

    public function test_a_user_buying_from_a_shipping_agency_names_the_agency_sale(): void
    {
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $buyer = $this->makeUser(['coin_balance' => 0]);
        $agent = $this->makeUser();
        Auth::login($agent);

        $process = new \ReflectionMethod(ChargeRepoService::class, 'processUserCharge');
        $process->setAccessible(true);
        \Illuminate\Support\Facades\DB::transaction(fn () => $process->invoke(app(ChargeRepoService::class), ShippingAgency::findOrFail($agencyId), $buyer, 300, (int) $agent->id));

        $this->assertSame(300, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), 'the purchase itself went through');
        $this->assertSame([[$buyer->id, 300, false, RechargeCommission::SOURCE_AGENCY_SALE]], $this->spy->calls);
    }

    // ---------------------------------------------------------------- no pay: earnings and admin coins

    private function host(): User
    {
        ConvertRates::set(ConvertRates::SELF, 9000);
        ConvertRates::set(ConvertRates::USER, 8000);
        $user = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($user->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $user->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::login($user);

        return $user->fresh();
    }

    public function test_dollars_of_earnings_turned_into_coins_name_the_earnings_conversion_for_himself_and_for_another_user(): void
    {
        $from = $this->host();
        $to = $this->makeUser(['coin_balance' => 0]);

        app(ChargeRepoService::class)->chargeTo($from, $from, '10.00');
        app(ChargeRepoService::class)->chargeTo($from, $to, '10.00');

        $this->assertSame([
            [$from->id, 90000, false, RechargeCommission::SOURCE_EARNINGS_CONVERSION],
            [$to->id, 80000, false, RechargeCommission::SOURCE_EARNINGS_CONVERSION],
        ], $this->spy->calls);
    }

    public function test_a_rooms_earnings_turned_into_coins_name_the_room_earnings(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $roomId = DB::table('rooms')->insertGetId([
            'numid' => 'N' . bin2hex(random_bytes(8)), 'uid' => $owner->id, 'room_name' => 'SRC-ROOM', 'type' => 'audio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('room_target_earnings')->insert([
            'room_id' => $roomId, 'earning_usd' => 5, 'cut_amount' => 0, 'month' => (int) date('m'), 'year' => (int) date('Y'),
            'is_paid' => 0, 'diamond' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = $owner->fresh();
        Auth::login($owner);

        app(RoomEarningsToCoins::class)->chargeCoinsFromOwner(2, $owner->id, $owner->uid);

        $this->assertCount(1, $this->spy->calls);
        $this->assertSame([$owner->id, false, RechargeCommission::SOURCE_ROOM_EARNINGS], [$this->spy->calls[0][0], $this->spy->calls[0][2], $this->spy->calls[0][3]]);
    }

    public function test_coins_an_admin_adds_name_the_admin_charge_with_the_charge_row(): void
    {
        Cache::flush();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'src_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'sources', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'add-switch-charge-to-user')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => 'add-switch-charge-to-user', 'slug' => 'add-switch-charge-to-user', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $adminId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $victim = $this->makeUser(['coin_balance' => 1000]);
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');

        (new UsersChargeAction())->handle(new \Illuminate\Http\Request([
            'userId' => $victim->id, 'charge_type' => 'increment', 'amount' => 5, 'admin_note' => 'qa note for the charge',
        ]));

        $this->assertSame(1005, (int) DB::table('users')->where('id', $victim->id)->value('coin_balance'), 'the admin charge itself went through');
        $this->assertCount(1, $this->spy->calls);
        $this->assertSame([$victim->id, 5, true, RechargeCommission::SOURCE_ADMIN_CHARGE], $this->spy->calls[0]);
    }
}
