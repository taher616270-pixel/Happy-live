<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use Modules\PaymentGateways\Admin\Controllers\UserChargeHistoryController;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Entities\Charge;

/**
 * Owner 2026-11-05: an admin charging a user or a charge agency types a COIN COUNT; there is no price and no rate.
 *
 * Found on appgo-test: UsersChargeAction took dollars and converted them with `withdrawal_rate_user_to_user`, whose only
 * settings page lives in the SalaryWithdrawal feature. A build without it has no rate, so the operator could not give a user
 * a single coin. These tests run with NO rate configured at all, and once with a rate that must change nothing.
 */
class AdminChargeTakesCoinCountOnlyTest extends AgencyRegressionTestCase
{
    private const RATE_KEYS = ['withdrawal_rate_user_to_user', 'withdrawal_rate_user_to_agent', 'withdrawal_rate_user_to_self'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges', 'charge_invoices', 'admin_users', 'user_coin_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        $this->clearRates();
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
    }

    protected function tearDown(): void
    {
        $this->clearRates();
        parent::tearDown();
    }

    private function clearRates(): void
    {
        foreach (self::RATE_KEYS as $key) {
            DB::table('settings')->where('key', $key)->delete();
            Cache::forget($key);
        }
    }

    private function setRate(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        Cache::forget($key);
    }

    private function panelAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_coins_' . uniqid(), 'password' => bcrypt('qa'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    /** The action's own handle(), as the grid button reaches it: the guards under test are in the action, not in the route. */
    private function press(Admin $admin, string $action, array $payload): mixed
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $instance = new $action();
        if ($instance instanceof UsersChargeAction) {
            $instance->setUserId($payload['userId']);
        }

        return $instance->handle(new Request($payload));
    }

    private function user(int $balance = 0): User
    {
        $u = User::factory()->create(['coin_balance' => $balance, 'total_charge_coins' => 0, 'is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $u->forceFill(['uid' => $u->id])->save();

        return $u;
    }

    private function agency(int $coins = 0): ShippingAgency
    {
        $owner = $this->user();
        $id = $this->insertAgency(['app_owner_id' => $owner->id, 'coins' => $coins, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);

        return ShippingAgency::findOrFail($id);
    }

    private function toast(mixed $r): ?string
    {
        return $r->send()->getData(true)['toastr']['type'] ?? null;
    }

    private function chargeUser(Admin $admin, User $u, string $type, $amount, array $extra = []): mixed
    {
        return $this->press($admin, UsersChargeAction::class, array_merge([
            'userId' => $u->id, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'qa qa qa qa',
        ], $extra));
    }

    private function chargeAgency(Admin $admin, ShippingAgency $a, string $type, $amount, array $extra = []): mixed
    {
        return $this->press($admin, ChargeAction2::class, array_merge([
            'agency_id' => $a->id, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'qa qa qa qa',
        ], $extra));
    }

    // ------------------------------------------------------------------ admin -> user

    public function test_admin_gives_a_user_coins_with_no_rate_configured_anywhere(): void
    {
        $user = $this->user();

        $r = $this->chargeUser($this->panelAdmin(), $user, 'increment', 500);

        $this->assertSame('success', $this->toast($r), json_encode($r->send()->getData(true)));
        $this->assertSame(500, (int) $user->fresh()->coin_balance);
        $this->assertSame(500, (int) $user->fresh()->total_charge_coins, 'the charge total counts the coins');

        $charge = Charge::where('user_id', $user->id)->where('user_type', 'user')->sole();
        $this->assertSame(500, (int) $charge->amount);
        $this->assertSame(0.0, (float) $charge->usd, 'no price: nothing is recorded as dollars');
        $this->assertSame(0, (int) $charge->balance_before);
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user->id)->where('amount', 500)->count(), 'one ledger line of 500');
    }

    public function test_a_configured_rate_changes_nothing(): void
    {
        $this->setRate('withdrawal_rate_user_to_user', '7');
        $user = $this->user();

        $this->chargeUser($this->panelAdmin(), $user, 'increment', 500);

        $this->assertSame(500, (int) $user->fresh()->coin_balance, 'the coin count is the coin count, whatever a rate says');
    }

    public function test_admin_takes_coins_back_and_cannot_go_below_zero(): void
    {
        $user = $this->user(500);
        $admin = $this->panelAdmin();

        $this->assertSame('success', $this->toast($this->chargeUser($admin, $user, 'decrement', 200)));
        $this->assertSame(300, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, (int) $user->fresh()->total_charge_coins, "the charge total floors at zero");

        $over = $this->chargeUser($admin, $user, 'decrement', 301);
        $this->assertSame('error', $this->toast($over));
        $this->assertSame(300, (int) $user->fresh()->coin_balance, 'a debit larger than the balance moves nothing');
    }

    public function test_user_charge_refuses_anything_that_is_not_a_whole_positive_count(): void
    {
        $user = $this->user(10);
        $admin = $this->panelAdmin();

        foreach (['1.5', '0', '-5', '1e3', 'abc', '', '0x10', '1000000001', '10000000000'] as $bad) {
            $r = $this->chargeUser($admin, $user, 'increment', $bad);
            $this->assertNotSame('success', $this->toast($r), "[$bad] must be refused");
        }
        $this->assertSame(10, (int) $user->fresh()->coin_balance);
        $this->assertSame(0, Charge::where('user_id', $user->id)->count());
    }

    public function test_a_large_user_charge_needs_no_reason(): void
    {
        $user = $this->user();

        $r = $this->chargeUser($this->panelAdmin(), $user, 'increment', 10001, ['admin_note' => '']);

        $this->assertSame('success', $this->toast($r));
        $this->assertSame(10001, (int) $user->fresh()->coin_balance);
    }

    // ------------------------------------------------------------------ admin -> charge agency

    public function test_admin_gives_a_charge_agency_coins_with_no_rate_configured_anywhere(): void
    {
        $agency = $this->agency();

        $r = $this->chargeAgency($this->panelAdmin(), $agency, 'increment', 300);

        $this->assertSame('success', $this->toast($r), json_encode($r->send()->getData(true)));
        $this->assertSame(300, (int) $agency->fresh()->coins);
        $charge = Charge::where('user_id', $agency->id)->where('user_type', 'agency')->sole();
        $this->assertSame(300, (int) $charge->amount);
        $this->assertSame(0.0, (float) $charge->usd);
        $this->assertSame(0, (int) $charge->balance_before);
    }

    public function test_agency_rate_changes_nothing_and_debit_is_bounded_by_the_balance(): void
    {
        $this->setRate('withdrawal_rate_user_to_agent', '9');
        $agency = $this->agency(100);
        $admin = $this->panelAdmin();

        $this->assertSame('success', $this->toast($this->chargeAgency($admin, $agency, 'decrement', 40)));
        $this->assertSame(60, (int) $agency->fresh()->coins);

        try {
            $this->chargeAgency($admin, $agency, 'decrement', 61);
            $this->fail('a debit larger than the agency balance went through');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('Insufficient agency balance'), $e->getMessage());
        }
        $this->assertSame(60, (int) $agency->fresh()->coins);
    }

    public function test_agency_charge_refuses_a_fraction_and_a_zero(): void
    {
        $agency = $this->agency(5);
        $admin = $this->panelAdmin();

        foreach (['0.5', '0', '-1', '2.25', '1e2'] as $bad) {
            $this->assertNotSame('success', $this->toast($this->chargeAgency($admin, $agency, 'increment', $bad)), "[$bad]");
        }
        $this->assertSame(5, (int) $agency->fresh()->coins);
    }

    // ------------------------------------------------------------------ agency -> user / agency (coin transfers)

    public function test_an_agency_transfer_to_a_user_is_a_coin_count_and_records_no_dollars(): void
    {
        $this->setRate('withdrawal_rate_user_to_user', '2');
        $agency = $this->agency(100);
        $owner = User::find($agency->app_owner_id);
        $receiver = $this->user();
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'user', 'id' => $receiver->id, 'amount' => 40]));

        $this->assertSame(60, (int) $agency->fresh()->coins);
        $this->assertSame(40, (int) $receiver->fresh()->coin_balance);
        $charge = Charge::where('user_id', $receiver->id)->where('charger_type', 'agency')->sole();
        $this->assertSame(0.0, (float) $charge->usd, 'a coin transfer between people carries no price');
    }

    public function test_an_agency_transfer_to_another_agency_works_without_a_rate_and_records_no_dollars(): void
    {
        $from = $this->agency(100);
        $to = $this->agency(0);
        $owner = User::find($from->app_owner_id);
        Auth::login($owner);

        app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'agency', 'id' => $to->id, 'amount' => 25]));

        $this->assertSame(75, (int) $from->fresh()->coins);
        $this->assertSame(25, (int) $to->fresh()->coins);
        $this->assertSame(0.0, (float) Charge::where('user_id', $to->id)->where('user_type', 'agency')->sole()->usd);
    }

    public function test_an_agency_owner_sending_money_to_a_user_needs_no_rate(): void
    {
        $agency = $this->agency(90); // the send spends the agency coins (owner 2026-11-21)
        $owner = User::find($agency->app_owner_id);
        $receiver = $this->user();
        Auth::login($owner);
        DB::table('agencies')->where('id', $agency->id)->update(['status' => 1]);

        app(ChargeRepoService::class)->sendMoney($owner->fresh(), $receiver->id, 30);

        $this->assertSame(30, (int) $receiver->fresh()->coin_balance);
        $this->assertSame(0.0, (float) Charge::where('user_id', $receiver->id)->sole()->usd);
    }

    // ------------------------------------------------------------------ old rows still render

    public function test_an_old_charge_row_with_dollars_still_renders(): void
    {
        $html = UserChargeHistoryController::renderUsdColumn(12.5);
        $this->assertStringContainsString('12.50', $html);
        $this->assertStringContainsString('0.00', UserChargeHistoryController::renderUsdColumn(0));
    }
}
