<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-08-31: limit_daily_withdrawal (a settings-table value,
 * =1000 on the demo) must no longer gate internal wallet transfers — it was
 * blocking a $1 "send to user" with "you cannot transfer less than 1000".
 * Internal transfers (self / another user) now enforce a fixed $1 floor,
 * \Modules\Wallet\Support\InternalTransferFloor::MIN_USD, hardcoded (not a settings key). A
 * shipping-agency transfer is unaffected: it keeps its own panel-configurable
 * floor, min_withdraw_shipping.
 *
 * Targets:
 *   app/Http/Controllers/Api/V1/ChargeController::chargeTo/chargeToUser/chargeToAgency
 *   Modules/UsersWallet/Http/Controllers/Api/UsersWalletController::transferToUser
 *   app/Http/Controllers/Api/V1/ChargeController::chargeRates (new endpoint)
 *
 * Black-box HTTP tests (real Sanctum token, full middleware stack), same
 * style as WalletTransferWithdrawGatesTest. Runs against real MySQL (see
 * RegressionTestCase).
 */
class TransferMinimumAndRatesTest extends AgencyRegressionTestCase
{
    private array $touchedSettings = [
        'stop_charge', 'convert_pct_dollar_self', 'convert_pct_dollar_user', 'convert_pct_dollar_agent', 'withdraw_from_day', 'withdraw_to_day', 'limit_daily_withdrawal',
        'withdrawal_rate_user_to_self', 'withdrawal_rate_user_to_user', 'withdrawal_rate_user_to_agent',
        'min_withdraw_shipping', 'charge_user_to_self', 'charge_user_to_user', 'charge_user_to_agent',
        'transfer_salary_reliable_shipping_agency',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('personal_access_tokens')) {
            $this->markTestSkipped('personal_access_tokens missing; sanctum not provisioned.');
        }
        foreach (['user_target_earnings', 'agencies', 'users_wallets'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        // The chargeTo() dispatcher hard-throws if this is falsy; the
        // "agencies" app-feature middleware defaults to enabled but is
        // memoized forever, so clear any stale value from a prior process.
        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');

        $this->putSetting('stop_charge', '0');
        // The exact demo value from the incident report — proves it no longer
        // gates internal transfers once seeded.
        $this->putSetting('limit_daily_withdrawal', '1000');
        $this->putSetting('withdrawal_rate_user_to_self', '7000');
        $this->putSetting('withdrawal_rate_user_to_user', '7000');
        $this->putSetting('withdrawal_rate_user_to_agent', '8000');
        $this->putSetting('min_withdraw_shipping', '10');
        // the price of a charge is N x the conversion percent of its destination: a database that has none gets one (the tests that need it unset delete it themselves)
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::SELF, 10000);
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::USER, 10000);
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::AGENT, 8000);
        $this->openWindow();
    }

    protected function tearDown(): void
    {
        foreach ($this->touchedSettings as $k) {
            Cache::forget($k);
        }
        Cache::forget('app_feature_status_agencies');
        parent::tearDown();
    }

    // ---- helpers -----------------------------------------------------------

    private function putSetting(string $key, string $value): void
    {
        Cache::forget($key);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
        );
        Cache::forget($key);
    }

    private function openWindow(): void
    {
        $this->putSetting('withdraw_from_day', '1');
        $this->putSetting('withdraw_to_day', '31');
    }

    private function closeWindow(): void
    {
        $today = (int) date('j');
        $d = $today === 1 ? 2 : 1;
        $this->putSetting('withdraw_from_day', (string) $d);
        $this->putSetting('withdraw_to_day', (string) $d);
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id); // let CheckLatestToken self-heal from DB
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function seedWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** Required by ChargeRepoService::chargeTo/chargeToAgency -> incrementCutAmount(). */
    private function seedSalaryRow(int $userId): void
    {
        DB::table('user_target_earnings')->insert([
            'user_id' => $userId,
            'earning_usd' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'),
            'is_paid' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function available(int $userId): float
    {
        $w = DB::table('users_wallets')->where('user_id', $userId)->first();
        if (!$w) {
            return 0.0;
        }
        return round(((float) $w->balance) - ((float) $w->cut_amount) - ((float) $w->pending_amount), 2);
    }

    // ================= charge_to: fixed $1 floor (self / user) =============

    public function test_transfer_of_exactly_one_dollar_to_another_user_passes(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);
        $this->seedSalaryRow($from->id);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 1,
        ]);

        $res->assertStatus(201);
        $this->assertSame(9.0, $this->available($from->id), 'Exactly $1 must be accepted — the floor is inclusive.');
    }

    public function test_transfer_of_half_dollar_to_another_user_is_refused(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);
        $this->seedSalaryRow($from->id);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 0.5,
        ]);

        $res->assertStatus(422);
        $res->assertJsonFragment(['message' => __('wallet::api_responses.min_withdrawal_amount', ['amount' => 1])]);
        $this->assertSame(10.0, $this->available($from->id), 'A below-minimum transfer moves no money.');
    }

    public function test_self_transfer_of_exactly_one_dollar_passes(): void
    {
        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 10);
        $this->seedSalaryRow($user->id);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $user->id, 'usd' => 1,
        ]);

        $res->assertStatus(201);
        $this->assertSame(9.0, $this->available($user->id));
    }

    public function test_self_transfer_of_0_99_is_refused(): void
    {
        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 10);
        $this->seedSalaryRow($user->id);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $user->id, 'usd' => 0.99,
        ]);

        $res->assertStatus(422);
        $this->assertSame(10.0, $this->available($user->id));
    }

    public function test_daily_withdrawal_limit_no_longer_blocks_internal_transfer(): void
    {
        // Reproduces the owner's original report: 1000 used to reject a $1 send.
        $this->putSetting('limit_daily_withdrawal', '1000');

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);
        $this->seedSalaryRow($from->id);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 1,
        ]);

        $res->assertStatus(201);
    }

    // ================= wallets/transfer mirrors the same $1 floor ==========

    public function test_wallet_transfer_endpoint_refuses_below_one_dollar(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 0.5,
        ]);

        $res->assertStatus(422);
        $this->assertSame(10.0, $this->available($from->id));
    }

    public function test_wallet_transfer_endpoint_accepts_exactly_one_dollar(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', [
            'user_id' => $to->id, 'amount' => 1,
        ]);

        $res->assertStatus(200);
        $this->assertSame(9.0, $this->available($from->id));
    }

    /** owner decision 11-13: a transfer to a user is a charge, open on any day (the withdraw days are the withdrawal's alone) */
    public function test_wallet_transfer_endpoint_is_open_on_a_day_the_withdraw_window_is_closed(): void
    {
        $this->closeWindow();
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);

        $res = $this->actingAsUser($from)->postJson('/api/wallets/transfer', ['user_id' => $to->id, 'amount' => 1]);

        $res->assertStatus(200);
        $this->assertSame(9.0, $this->available($from->id), 'the closed withdraw window did not stop it');
    }

    // ================= shipping agency: min_withdraw_shipping unaffected ===

    public function test_shipping_agency_transfer_below_its_own_minimum_is_still_refused(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 100);
        $this->seedSalaryRow($from->id);

        $agencyId = $this->insertAgency(['type' => 2, 'coins' => 0]);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'agency', 'to_id' => $agencyId, 'usd' => 5, // below the seeded $10 shipping floor
        ]);

        $res->assertStatus(422);
        $res->assertJsonFragment(['message' => __('bd::api_responses.min_withdraw_shipping_amount', ['amount' => 10])]);
        $this->assertSame(100.0, $this->available($from->id));
    }

    // ================= security gates untouched by the minimum removal =====

    public function test_transfer_still_blocked_when_stop_charge_is_engaged(): void
    {
        $this->putSetting('stop_charge', '1');

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 1,
        ]);

        // meow-live-backend#383: this comment used to claim a
        // pre-existing apiResponse() argument-order bug here (404 landing in
        // $data instead of $statusCode). Re-checked: ChargeController::
        // chargeToUser()'s stop_charge branch already calls apiResponse(0,
        // __('wallet::api_responses.freeze_charge_settings'), null, 404) — the correct
        // 4-argument form, 404 genuinely in the statusCode slot. 404 is also
        // the same status every other freeze/frozen refusal in this codebase
        // answers with (ChargeController's other freeze branches,
        // UsersWalletController, SalaryTransaction's controllers), and
        // app/lib/src/core/network/network_exceptions.dart switches on 404
        // explicitly. The real bug this comment described was already fixed;
        // only this assertion was left behind expecting the old broken 422.
        $res->assertStatus(404);
        $this->assertSame(10.0, $this->available($from->id));
    }

    /** owner decision 11-13: the withdraw days are the withdrawal's alone, a charge is open on any day (PaymentGateways 1.10.82) */
    public function test_transfer_is_open_on_a_day_the_withdraw_window_is_closed(): void
    {
        $this->closeWindow();

        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 10);
        $this->seedSalaryRow($from->id);

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 1,
        ]);

        $res->assertStatus(201);
        $this->assertSame(9.0, $this->available($from->id), 'a closed withdraw window does not stop a charge');
    }

    public function test_transfer_still_blocked_when_balance_insufficient(): void
    {
        $from = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $to = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($from->id, 0.5); // above $0, below the $1 requested

        $res = $this->actingAsUser($from)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $to->id, 'usd' => 1,
        ]);

        // meow-live-backend#383: same re-check as the stop_charge
        // test above. ChargeController::chargeToUser()'s insufficient-balance
        // branch calls apiResponse(0, __('wallet::api_responses.insufficient_balance'),
        // null, 407) — correct 4-argument form, and 407 is ApiResponseService::
        // insufficientBalance()'s own documented default, the status every
        // other balance refusal in this codebase already answers with. Only
        // this assertion was left behind expecting the old broken 422.
        $res->assertStatus(407);
        $res->assertJsonFragment(['message' => __('wallet::api_responses.insufficient_balance')]);
        $this->assertSame(0.5, $this->available($from->id), 'A rejected charge must move no money.');
    }

    // ================= GET agencies/charge-rates ============================

    public function test_charge_rates_returns_expected_shape_with_no_extra_field_and_ignores_injected_ids(): void
    {
        $me = $this->makeUser();
        $other = $this->makeUser();
        $this->seedWallet($me->id, 42.5);
        $this->seedWallet($other->id, 999999);

        // IDOR probe: id/user_id in the querystring must be fully ignored.
        $res = $this->actingAsUser($me)->getJson('/api/agencies/charge-rates?user_id=' . $other->id . '&id=' . $other->id);

        $res->assertStatus(200);
        $data = $res->json('data');

        $this->assertEqualsCanonicalizing(
            ['rates', 'enabled', 'minimums', 'balance_usd'],
            array_keys($data),
            'No extra top-level field must ride this response.'
        );
        $this->assertEqualsCanonicalizing(['self', 'user', 'agency'], array_keys($data['rates']));
        $this->assertEqualsCanonicalizing(['self', 'user', 'agency'], array_keys($data['enabled']));
        $this->assertEqualsCanonicalizing(['self', 'user', 'agency'], array_keys($data['minimums']));

        // the price is N x the conversion percent of the destination (the wallet's ConvertRates), no longer a setting of its own per destination
        $this->assertEquals(\Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::SELF), $data['rates']['self']);
        $this->assertEquals(\Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::USER), $data['rates']['user']);
        $this->assertEquals(\Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::AGENT), $data['rates']['agency']);
        $this->assertTrue($data['enabled']['self']);
        $this->assertTrue($data['enabled']['user']);
        $this->assertTrue($data['enabled']['agency']);
        $this->assertEquals(1, $data['minimums']['self']);
        $this->assertEquals(1, $data['minimums']['user']);
        $this->assertEquals(10, $data['minimums']['agency']);
        $this->assertArrayNotHasKey('withdraw_window_open', $data, 'a charge has no day window: the days belong to the withdrawal');

        // IDOR guard: balance must be the AUTHENTICATED user's ($42.5), never $other's.
        $this->assertSame('42.5', $data['balance_usd']);
    }

    public function test_charge_rates_returns_null_for_an_unconfigured_rate(): void
    {
        $key = \Modules\Wallet\Support\ConvertRates::key(\Modules\Wallet\Support\ConvertRates::AGENT);
        Cache::forget($key);
        DB::table('settings')->where('key', $key)->delete();

        $me = $this->makeUser();
        $this->seedWallet($me->id, 0);

        $res = $this->actingAsUser($me)->getJson('/api/agencies/charge-rates');

        $res->assertStatus(200);
        $this->assertNull($res->json('data.rates.agency'), 'An unset rate must surface as null, never a silent 0.');
        $this->assertEquals(\Modules\Wallet\Support\ConvertRates::coinsPerUsd(\Modules\Wallet\Support\ConvertRates::SELF), $res->json('data.rates.self'));
    }
}
