<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\PaymentGateways\Admin\Controllers\ChargesSettingController;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Services\UserWalletService;
use Modules\Wallet\Support\ConvertRates;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Owner decision 2026-11-13: the days of the month belong to the withdrawal only; charging (a dollar balance into coins) is open on any day. The three
 * switches charge_user_to_self / _user / _agent shut only their own kind, and the two switches of a charging agent are saved from this feature's charge settings page.
 */
final class ChargeIgnoresWithdrawDaysTest extends AgencyRegressionTestCase
{
    use PricesByConversion;
    use ProvisionsAdminRbac;

    private const KEYS = ['withdraw_from_day', 'withdraw_to_day', 'charge_user_to_self', 'charge_user_to_user', 'charge_user_to_agent', 'charge_agent_to_user', 'charge_agent_to_agent', 'stop_charge'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);
        $this->setting('stop_charge', '0');
        $this->priceByConversion(ConvertRates::SELF, 3000);
        $this->priceByConversion(ConvertRates::USER, 7000);
        $this->priceByConversion(ConvertRates::AGENT, 9000);
        // a window that does not hold today (the day after today, one day long)
        $this->setting('withdraw_from_day', (string) (((int) date('j')) % 31 + 1));
        $this->setting('withdraw_to_day', (string) (((int) date('j')) % 31 + 1));
    }

    protected function tearDown(): void
    {
        DB::table('settings')->whereIn('key', [...self::KEYS, ConvertRates::key(ConvertRates::AGENT), ConvertRates::key(ConvertRates::USER), ConvertRates::key(ConvertRates::SELF)])->delete();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('all_settings');
    }

    private function host(float $usd): User
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        UserWalletService::storeTransaction($user->id, 'add', $usd, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        // the earnings a host sends from (the dollars cut by a transfer are cut from them too)
        DB::table('user_target_earnings')->insert([
            'user_id' => $user->id, 'earning_usd' => (string) $usd, 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function asUser(User $user, array $input): Request
    {
        $request = Request::create('/', 'POST', $input);
        $request->setUserResolver(fn () => $user);
        \Illuminate\Support\Facades\Auth::login($user);

        return $request;
    }

    private function sendUsd(User $from, User $to, string $usd = '4'): \Illuminate\Http\JsonResponse
    {
        return app(ChargeController::class)->chargeTo($this->asUser($from->fresh(), ['type' => 'user', 'to_id' => $to->id, 'usd' => $usd]));
    }

    private function assertSend(int $status, User $from, User $to): void
    {
        $answer = $this->sendUsd($from, $to);
        $this->assertSame($status, $answer->getStatusCode(), $answer->getContent() . ' salary now ' . $from->fresh()->salary . ' wallet ' . json_encode(DB::table('users_wallets')->where('user_id', $from->id)->first()));
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    public function test_the_charge_settings_answer_carries_no_withdrawal_days(): void
    {
        $data = app(ChargeController::class)->chargeRates($this->asUser($this->host(10), []))->getData(true)['data'];

        foreach (['withdraw_window_open', 'withdraw_from_day', 'withdraw_to_day'] as $gone) {
            $this->assertArrayNotHasKey($gone, $data);
        }
        $this->assertArrayHasKey('enabled', $data);
    }

    public function test_a_host_charging_himself_or_a_user_outside_the_withdrawal_days_is_accepted(): void
    {
        $host = $this->host(100);
        $other = $this->makeUser(['coin_balance' => 0]);

        $this->assertSend(201, $host, $host);
        $this->assertSame((int) ConvertRates::coinsForUsd('4.00', ConvertRates::SELF)['coins'], $this->coins($host));

        $this->assertSend(201, $host, $other);
        $this->assertSame((int) ConvertRates::coinsForUsd('4.00', ConvertRates::USER)['coins'], $this->coins($other));
    }

    public function test_an_agency_owner_charging_from_the_agency_earnings_outside_the_withdrawal_days_is_accepted(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, '50', 'agency_commission');
        $other = $this->makeUser(['coin_balance' => 0]);

        $logged = [];
        Log::listen(function ($m) use (&$logged) {
            $logged[] = $m->message . ' ' . json_encode($m->context);
        });
        $answer = app(ChargeController::class)->ChargeDollarForOwner($this->asUser($owner->fresh(), ['type' => 'user', 'id' => $other->id, 'amount' => 4]));

        $this->assertSame(200, $answer->getStatusCode(), $answer->getContent() . ' ' . implode(' | ', $logged));
        $this->assertSame((int) ConvertRates::coinsForUsd('4.00', ConvertRates::USER)['coins'], $this->coins($other));
    }

    public function test_the_closed_user_to_user_switch_stops_only_a_charge_to_another_user(): void
    {
        $host = $this->host(100);
        $other = $this->makeUser(['coin_balance' => 0]);

        $this->setting('charge_user_to_user', '0');

        $this->assertSend(403, $host, $other);
        $this->assertSame(0, $this->coins($other));
        $this->assertSend(201, $host, $host);
    }

    public function test_the_closed_user_to_self_switch_stops_only_a_charge_to_himself(): void
    {
        $host = $this->host(100);
        $other = $this->makeUser(['coin_balance' => 0]);

        $this->setting('charge_user_to_self', '0');

        $this->assertSend(403, $host, $host);
        $this->assertSame(0, $this->coins($host));
        $this->assertSend(201, $host, $other);
    }

    public function test_a_switch_that_is_not_sent_is_not_touched(): void
    {
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-sw2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA sw2', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        $this->setting('charge_agent_to_user', '1');
        $this->setting('charge_agent_to_agent', '1');
        $page = app(ChargesSettingController::class);

        $page->saveAgentSwitches(Request::create('/', 'POST', []));
        Cache::forget('all_settings');
        $this->assertSame(1, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_user'));
        $this->assertSame(1, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_agent'));

        $page->saveAgentSwitches(Request::create('/', 'POST', ['charge_agent_to_agent' => '0']));
        Cache::forget('all_settings');
        $this->assertSame(1, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_user'), 'the switch that was not sent changed');
        $this->assertSame(0, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_agent'));
    }

    public function test_the_two_switches_of_a_charging_agent_are_saved_from_the_charge_settings_page_and_read_back(): void
    {
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-sw-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA sw', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        $page = app(ChargesSettingController::class);

        // the key is read by the ChargeController with a missing row = on; the form sends the checkbox as 0 / 1
        $page->saveAgentSwitches(Request::create('/', 'POST', ['charge_agent_to_user' => '0', 'charge_agent_to_agent' => '1']));
        Cache::forget('all_settings');
        $this->assertSame(0, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_user'));
        $this->assertSame(1, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_agent'));

        $page->saveAgentSwitches(Request::create('/', 'POST', ['charge_agent_to_user' => '1', 'charge_agent_to_agent' => '0']));
        Cache::forget('all_settings');
        $this->assertSame(1, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_user'));
        $this->assertSame(0, (int) \App\Helpers\Common::getSettingValue('charge_agent_to_agent'));

        // the route that carries the form is declared with the page, in the admin routes of the feature
        $this->assertStringContainsString("'/charges-settings/agent-switches'", (string) file_get_contents(base_path('Modules/PaymentGateways/Routes/admin.php')));
    }
}
