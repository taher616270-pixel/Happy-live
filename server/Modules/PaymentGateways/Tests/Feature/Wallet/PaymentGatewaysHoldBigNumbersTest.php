<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner's rule 2026-11-16: every coin figure holds 9e15 (a buyer who sets $1 = 50,000,000 coins reaches 100 billion at once).
 * The three INT columns of this feature are BIGINT, the admin charge of an agency and of a user takes 16 digits (the amount typed again above one
 * billion), and the agent's transfer ceiling is the same 9e15.
 */
class PaymentGatewaysHoldBigNumbersTest extends RegressionTestCase
{
    private const HUNDRED_BILLION = 100_000_000_000;

    /** the first figure that needs the amount typed again: one above the shared ceiling of one correction (never a number written here) */
    private function aboveTheCeiling(): int
    {
        return \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::MAX_COINS + 1;
    }

    private function actAsAdmin(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'bn_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Big Admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Cache::increment('admin_perm_cache_version');
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    private function agency(int $coins): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'name' => 'BN-' . uniqid(), 'coins' => $coins,
            'country_id' => null, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function press(string $class, array $payload): string
    {
        $request = Request::create('/x', 'POST', $payload);
        $this->app->instance('request', $request);
        $action = $class === ChargeAction2::class ? new ChargeAction2() : (new UsersChargeAction())->setUserId($payload['userId'] ?? null);
        $response = $action->handle($request);
        $data = method_exists($response, 'send') ? $response->send()->getData(true) : [];

        return (string) ($data['toastr']['type'] ?? 'none');
    }

    public function test_the_three_columns_hold_a_hundred_billion_and_nine_e15(): void
    {
        $user = DB::table('users')->insertGetId(['name' => 'bn', 'uid' => (string) random_int(10000000, 99999999), 'sub_charger_coins' => -self::HUNDRED_BILLION, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(-self::HUNDRED_BILLION, (int) DB::table('users')->where('id', $user)->value('sub_charger_coins'));
        DB::table('users')->where('id', $user)->update(['sub_charger_coins' => 9_000_000_000_000_000]);
        $this->assertSame(9_000_000_000_000_000, (int) DB::table('users')->where('id', $user)->value('sub_charger_coins'));

        $request = DB::table('agent_earning_withdrawal_requests')->insertGetId([
            'agency_id' => 1, 'status' => 0, 'type' => 1, 'payment_gateway_id' => $this->gateway(), 'usd' => self::HUNDRED_BILLION, 'coins' => 9_000_000_000_000_000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = DB::table('agent_earning_withdrawal_requests')->where('id', $request)->first();
        $this->assertSame(self::HUNDRED_BILLION, (int) $row->usd);
        $this->assertSame(9_000_000_000_000_000, (int) $row->coins);
    }

    private function gateway(): int
    {
        return (int) (DB::table('payment_gateways')->value('id') ?? DB::table('payment_gateways')->insertGetId(['title' => 'g', 'photo' => 'g.png', 'created_at' => now(), 'updated_at' => now()]));
    }

    public function test_the_admin_charges_an_agency_a_hundred_billion_when_he_types_the_amount_again(): void
    {
        $this->actAsAdmin();
        $agency = $this->agency(40);
        $big = $this->aboveTheCeiling();

        $this->assertSame('error', $this->press(ChargeAction2::class, ['agency_id' => $agency, 'charge_type' => 'increment', 'amount' => (string) $big]), 'no confirmation above the shared ceiling');
        $this->assertSame(40, (int) DB::table('agencies')->where('id', $agency)->value('coins'));

        $this->assertSame('success', $this->press(ChargeAction2::class, ['agency_id' => $agency, 'charge_type' => 'increment', 'amount' => (string) $big, 'confirm_amount' => (string) $big]));
        $this->assertSame($big + 40, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
        $this->assertSame($big + 40, (int) DB::table('charges')->where('user_id', $agency)->latest('id')->value('balance_after'));
    }

    public function test_one_press_takes_sixteen_digits_up_to_nine_e15_and_no_more(): void
    {
        $this->actAsAdmin();
        $agency = $this->agency(0);

        $this->assertSame('error', $this->press(ChargeAction2::class, ['agency_id' => $agency, 'charge_type' => 'increment', 'amount' => '9000000000000001', 'confirm_amount' => '9000000000000001']));
        $this->assertSame('error', $this->press(ChargeAction2::class, ['agency_id' => $agency, 'charge_type' => 'increment', 'amount' => '10000000000000000', 'confirm_amount' => '10000000000000000']));
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency)->value('coins'));

        $this->assertSame('success', $this->press(ChargeAction2::class, ['agency_id' => $agency, 'charge_type' => 'increment', 'amount' => '9000000000000000', 'confirm_amount' => '9000000000000000']));
        $this->assertSame(9_000_000_000_000_000, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
    }

    public function test_the_admin_charges_a_user_a_hundred_billion_when_he_types_the_amount_again(): void
    {
        $this->actAsAdmin();
        $big = $this->aboveTheCeiling();
        $user = \App\Models\User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 5]);

        $this->assertSame('error', $this->press(UsersChargeAction::class, ['userId' => $user->id, 'charge_type' => 'increment', 'amount' => (string) $big]));
        $this->assertSame(5, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));

        $this->assertSame('success', $this->press(UsersChargeAction::class, ['userId' => $user->id, 'charge_type' => 'increment', 'amount' => (string) $big, 'confirm_amount' => (string) $big]));
        $this->assertSame($big + 5, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    public function test_the_agent_transfer_ceiling_is_nine_e15_and_a_hundred_billion_is_a_whole_coin_figure(): void
    {
        $this->assertSame(9_000_000_000_000_000, ChargeRepoService::MAX_AGENCY_TRANSFER);

        $whole = new \ReflectionMethod(ChargeRepoService::class, 'wholeCoins');
        $whole->setAccessible(true);
        $service = app(ChargeRepoService::class);
        $this->assertSame(self::HUNDRED_BILLION, $whole->invoke($service, self::HUNDRED_BILLION));
        $this->assertSame(self::HUNDRED_BILLION, $whole->invoke($service, (string) self::HUNDRED_BILLION));
        $this->expectException(\Exception::class);
        $whole->invoke($service, 9_000_000_000_000_001);
    }
}
