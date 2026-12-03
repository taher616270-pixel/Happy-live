<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Support\ConvertRates;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\PaymentGateways\Services\ChargeRepoService;
use App\Helpers\Common;
use App\Models\User;
use Modules\Wallet\Events\CoinsRecharged;
use Illuminate\Support\Facades\Event;
use Modules\Wallet\Entities\CoinLog;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The charge path announces the RIGHT user and the RIGHT number of coins (what insertCharging got before the port), once, after
 * the charge. Run on a real charge with a recording listener on CoinsRecharged (the event the medals feature listens to) - one test per call site (six sites), each
 * asserting the user AND the number of coins the receiver actually got (read back from `users.coin_balance`), so a site that passes another
 * amount (0, the dollars, a stale variable) falls.
 */
class ChargeAchievementProgressCallerArgumentsTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    /** @var list<array{0:int,1:mixed}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        Event::listen(CoinsRecharged::class, fn (CoinsRecharged $e) => $this->record($e->userId, $e->amount));
    }

    /** a person a transfer can name: with the special-id add-on the typed number is matched against users.uid, which a factory user does not carry */
    private function named(User $user): User
    {
        if (Schema::hasColumn('users', 'uid')) {
            DB::table('users')->where('id', $user->id)->update(['uid' => (string) $user->id]);
        }

        return $user->fresh();
    }

    public function record(int $userId, $coins): void
    {
        $this->calls[] = [$userId, $coins];
    }

    private function coinBalance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function assertBooked(User $receiver, int $coinsReceived): void
    {
        $this->assertGreaterThan(0, $coinsReceived, 'the fixture really moved coins');
        $this->assertCount(1, $this->calls, 'the recharge is announced once, after the charge');
        $this->assertSame($receiver->id, $this->calls[0][0], 'for the user who got the coins');
        $this->assertSame($coinsReceived, (int) $this->calls[0][1], 'with exactly the coins he got');
    }

    private function putSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
    }

    private function prepareHttpCharges(): void
    {
        foreach (['charges', 'user_settings', 'configs', 'personal_access_tokens', 'agency_wallets'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
        Http::fake();
        Queue::fake();
        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');
        $this->putSetting('stop_charge', '0');
        $this->priceByConversion(ConvertRates::USER, 50);
        $this->putSetting('withdraw_from_day', '1');
        $this->putSetting('withdraw_to_day', '31');
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_a_user_to_user_charge_books_the_coins_the_receiver_got(): void
    {
        $from = $this->makeUser(['coin_balance' => 0]);
        $to = $this->makeUser(['coin_balance' => 0]);
        DB::table('users_wallets')->insert(['user_id' => $from->id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_target_earnings')->insert(['user_id' => $from->id, 'earning_usd' => 100, 'agency_earning_usd' => 0, 'db' => 0, 'app_profit' => 0, 'cut_amount' => 0, 'month' => (int) date('m'), 'year' => (int) date('Y'), 'created_at' => now(), 'updated_at' => now()]);
        Auth::login($from->fresh());

        $this->priceByConversion(ConvertRates::USER, 50);
        app(ChargeRepoService::class)->chargeTo($from->fresh(), $to->fresh(), 6);

        $this->assertBooked($to, $this->coinBalance($to));
        $this->assertSame(300, $this->coinBalance($to));
    }

    public function test_an_agency_to_user_charge_books_the_coins_the_receiver_got(): void
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        DB::table('agencies')->insert([
            'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'app_owner_id' => $owner->id, 'name' => 'QA-CA-' . uniqid(),
            'coins' => 1000, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(ChargeRepoService::class)->chargeAgencyToAnother($owner, new Request(['type' => 'user', 'id' => $receiver->id, 'amount' => 400]));

        $this->assertBooked($receiver, $this->coinBalance($receiver));
        $this->assertSame(400, $this->coinBalance($receiver));
    }

    public function test_the_send_money_endpoint_books_the_coins_the_receiver_got(): void
    {
        $this->prepareHttpCharges();
        $sender = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        // the send spends the agency coins (owner 2026-11-21)
        $this->insertAgency(['app_owner_id' => $sender->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 1000, 'country_id' => $this->sharedCountryId()]);
        $receiver = $this->named($this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]));

        $this->actingAsUser($sender->fresh())->postJson('/api/agencies/charge_co_for_users', ['amount' => 300, 'to_user_id' => $receiver->id])->assertOk();

        $this->assertBooked($receiver, $this->coinBalance($receiver));
        $this->assertSame(300, $this->coinBalance($receiver));
    }

    public function test_the_dollar_transfer_endpoint_books_the_coins_the_receiver_got(): void
    {
        $this->prepareHttpCharges();
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, '100', 'agency_commission');
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);

        $this->actingAsUser($owner->fresh())->postJson('/api/agencies/charge_dollar_for_owner', ['type' => 'user', 'id' => $receiver->id, 'amount' => 5])->assertOk();

        $this->assertBooked($receiver, $this->coinBalance($receiver));
        $this->assertSame(250, $this->coinBalance($receiver), '5 dollars at 50 coins a dollar: the coins, not the dollars');
    }

    public function test_the_dollar_transfer_without_a_conversion_percent_is_refused_and_never_priced_at_one_coin_a_dollar(): void
    {
        $this->prepareHttpCharges();
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::USER))->delete();
        Cache::forget('all_settings');
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, '100', 'agency_commission');
        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);

        $this->actingAsUser($owner->fresh())->postJson('/api/agencies/charge_dollar_for_owner', ['type' => 'user', 'id' => $receiver->id, 'amount' => 5]);

        $this->assertSame(0, $this->coinBalance($receiver), 'no price, no coins (it used to fall back to 1 coin per dollar)');
    }

    public function test_a_paid_gateway_order_books_the_coins_it_credited(): void
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $coinLog = CoinLog::create(['obtained_coins' => 7000, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'fawry', 'status' => 0, 'trx' => 'qa-ref-' . bin2hex(random_bytes(6))]);
        $gateway = new class {
            use \Modules\PaymentGateways\Traits\PaymentTrait;
        };

        $gateway->webhookPayment($coinLog->id, 'fawry');

        $this->assertBooked($user, $this->coinBalance($user));
        $this->assertSame(7000, $this->coinBalance($user));
    }
}
