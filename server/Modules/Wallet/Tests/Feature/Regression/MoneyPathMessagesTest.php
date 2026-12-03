<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * UX-copy regression guard for the money-path messages fixed today:
 *
 *  - ChargeController::chargeToUser / chargeToAgency / chargeFromAgencyToAnother
 *    no longer return hardcoded raw-English strings ('This value is not
 *    allowed', 'not found', 'please set the conversion rate in Withdrawal
 *    Settings', 'Not allowed To this agency or this not an agency',
 *    'missing_params', 'user_not_found', 'agency_not_found', 'value not
 *    allow') to an Arabic-first user base -- they now resolve through
 *    api_responses.* translation keys.
 *  - The conversion-rate-missing case is a real ops problem: the technical
 *    detail (which rate key, which users) is now Log::warning'd, while the
 *    user only ever sees the generic "service unavailable" message.
 *
 * Black-box HTTP tests (real Sanctum token, full middleware stack), same
 * style as TransferMinimumAndRatesTest. Runs against real MySQL (see
 * RegressionTestCase).
 */
class MoneyPathMessagesTest extends AgencyRegressionTestCase
{
    private array $touchedSettings = [
        'stop_charge', 'convert_pct_dollar_self', 'convert_pct_dollar_user', 'convert_pct_dollar_agent',
        'charge_user_to_self', 'charge_user_to_user', 'charge_user_to_agent',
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

        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');

        $this->putSetting('stop_charge', '0');
        // the price of a charge is N x the conversion percent of its destination: a database that has none gets one (the tests that need it unset delete it themselves)
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::SELF, 10000);
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::USER, 10000);
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::AGENT, 8000);
    }

    protected function tearDown(): void
    {
        foreach ($this->touchedSettings as $k) {
            Cache::forget($k);
        }
        Cache::forget('app_feature_status_agencies');
        parent::tearDown();
    }

    // ---- helpers (same style as TransferMinimumAndRatesTest) --------------

    private function putSetting(string $key, ?string $value): void
    {
        Cache::forget($key);
        if ($value === null) {
            DB::table('settings')->where('key', $key)->delete();
            return;
        }
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
        );
        Cache::forget($key);
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function seedWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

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

    // ================= chargeToUser: no raw English left ====================

    public function test_charge_to_user_invalid_amount_uses_a_translated_message_not_raw_english(): void
    {
        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 10);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $user->id, 'usd' => 0,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('paymentgateways::api_responses.invalid_amount'), $message);
        $this->assertNotSame('This value is not allowed', $message, 'the old raw-English literal must be gone');
    }

    public function test_charge_to_agency_not_found_uses_a_translated_message_not_raw_english(): void
    {
        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 10);
        $this->seedSalaryRow($user->id);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'agency', 'to_id' => 999999999, 'usd' => 1,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('paymentgateways::api_responses.agency_not_found'), $message);
        $this->assertNotSame('Not allowed To this agency or this not an agency', $message, 'the old raw-English literal must be gone');
    }

    public function test_charge_to_user_missing_conversion_rate_shows_generic_message_and_logs_the_technical_detail(): void
    {
        $this->putSetting('convert_pct_dollar_self', null);

        Log::spy();

        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 10);
        $this->seedSalaryRow($user->id);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'user', 'to_id' => $user->id, 'usd' => 1,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('paymentgateways::api_responses.service_unavailable'), $message);
        $this->assertStringNotContainsString('Withdrawal Settings', $message, 'the admin-facing technical wording must never reach the user');
        $this->assertStringNotContainsString('conversion rate', $message, 'the admin-facing technical wording must never reach the user');

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $logged) use ($user) {
                return str_contains($logged, 'no conversion percent for self')
                    && str_contains($logged, (string) $user->id);
            });
    }

    public function test_charge_to_agency_missing_conversion_rate_shows_generic_message_and_logs_the_technical_detail(): void
    {
        $agencyId = $this->insertAgency(['type' => 2, 'coins' => 0]);
        $this->putSetting('convert_pct_dollar_agent', null);

        Log::spy();

        $user = $this->makeUser(['earnings_transfer_enabled' => 0]);
        $this->seedWallet($user->id, 100);
        $this->seedSalaryRow($user->id);

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge_to', [
            'type' => 'agency', 'to_id' => $agencyId, 'usd' => 5,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('paymentgateways::api_responses.service_unavailable'), $message);
        $this->assertStringNotContainsString('Withdrawal Settings', $message);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $logged) use ($user) {
                return str_contains($logged, 'no conversion percent for the agency destination')
                    && str_contains($logged, (string) $user->id);
            });
    }

    // ================= chargeFromAgencyToAnother: no raw slugs left ========

    public function test_charge_agency_to_another_missing_params_is_translated_not_a_raw_slug(): void
    {
        $user = $this->makeUser();

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge-agency', ['type' => 'user']); // the door is named first (#1045: a missing or unknown type is refused before anything else), then the id and amount are missing

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('api_responses.missing_params'), $message);
        $this->assertNotSame('missing_params', $message, 'the raw internal slug must never reach the user');
    }

    public function test_charge_agency_to_another_user_not_found_is_translated_not_a_raw_slug(): void
    {
        $user = $this->makeUser();

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge-agency', [
            'type' => 'user', 'id' => 999999999, 'amount' => 1,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        // NOTE: Common::apiResponse() wraps the message in __() a second time
        // (already-translated text passed back through the translator), so
        // api_responses.user_not_found's English value ("user not found")
        // gets picked up by resources/lang/en.json's phrase dictionary
        // ("user not found" => "User not found") on a second pass. That
        // double-__() quirk is pre-existing in Common::apiResponse() (out of
        // this task's scope: Common.php is not a file we touch here) and only
        // re-cases the English string; it does not reintroduce the raw slug.
        // What this test guards is exactly that: the internal slug never
        // reaches the user.
        $this->assertNotSame('user_not_found', $message, 'the raw internal slug must never reach the user');
        $this->assertNotEmpty($message);
        $this->assertMatchesRegularExpression('/user/i', $message, 'must still be a real "user not found" sentence, not garbage');
    }

    public function test_charge_agency_to_another_agency_not_found_is_translated_not_a_raw_slug(): void
    {
        $user = $this->makeUser();

        $res = $this->actingAsUser($user)->postJson('/api/agencies/charge-agency', [
            'type' => 'agency', 'id' => 999999999, 'amount' => 1,
        ]);

        $res->assertStatus(422);
        $message = $res->json('message');

        $this->assertSame(__('paymentgateways::api_responses.agency_not_found'), $message);
        $this->assertNotSame('agency_not_found', $message, 'the raw internal slug must never reach the user');
    }
}
