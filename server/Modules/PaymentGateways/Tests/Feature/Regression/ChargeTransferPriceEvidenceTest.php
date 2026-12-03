<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Contracts\CoinRate as CoinRatePort;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\PaymentGateways\Tests\Support\PricesByConversion;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Support\ConvertRates;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A dollars-to-coins transfer is priced from the dollars alone, in whole cents, with the coins floored (never rounded up), and the SAME whole-cent
 * figure is what is cut from the sender; the price it was made at (N and the percent) is written on the transfer's row; and N is read inside the
 * transaction, after the sender's row is locked. The figures sit on the rounding edge on purpose: 1.01 at 33.33% is 3366.33 coins (3366, a ceil gives
 * 3367), 12.34 at 33.33% is 41129.22 (a dollar cut to the whole number gives 39996), 0.99 at 90% is 8910.
 */
class ChargeTransferPriceEvidenceTest extends AgencyRegressionTestCase
{
    use PricesByConversion;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['user_target_earnings', 'charges'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("`{$table}` missing in the test DB.");
            }
        }
        if (! Schema::hasColumn('charges', 'convert_bp')) {
            $this->markTestSkipped('charges.convert_bp is added by the migration 2026_11_12_300000: run the migrations on the test DB.');
        }
        $this->assertSame(10000, app(CoinRatePort::class)->current(), 'the figures below are for N = 10,000, the price a new server is seeded with');
    }

    private function sender(): \App\Models\User
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($user->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $user->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::login($user);

        return $user->fresh();
    }

    private function cut(int $userId): string
    {
        return bcadd((string) DB::table('user_target_earnings')->where('user_id', $userId)->value('cut_amount'), '0', 2);
    }

    /** @return array<string,array{0:string,1:int,2:int,3:string}> */
    public static function edges(): array
    {
        return [
            '1.01 at 33.33%' => ['1.01', 3333, 3366, '1.01'],
            '0.99 at 90%' => ['0.99', 9000, 8910, '0.99'],
            '12.34 at 33.33%' => ['12.34', 3333, 41129, '12.34'],
        ];
    }

    #[DataProvider('edges')]
    public function test_a_user_transfer_floors_the_coins_cuts_the_same_cents_and_writes_the_price_on_the_row(string $usd, int $bp, int $coins, string $cut): void
    {
        ConvertRates::set(ConvertRates::USER, $bp);
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        $priced = app(ChargeRepoService::class)->chargeTo($from, $to, $usd);

        $this->assertSame($coins, $priced['coins']);
        $this->assertSame($coins, (int) DB::table('users')->where('id', $to->id)->value('coin_balance'), 'the receiver got the floored coins');
        $this->assertSame($cut, $this->cut($from->id), 'the sender was cut the cents the coins were priced from');
        $row = Charge::where('charger_id', $from->id)->where('user_type', 'user')->orderByDesc('id')->firstOrFail();
        $this->assertSame($coins, (int) $row->amount);
        $this->assertSame(10000, (int) $row->rate_n, 'N is on the row');
        $this->assertSame($bp, (int) DB::table('charges')->where('id', $row->id)->value('convert_bp'), 'the percent is on the row');
        $this->assertSame($usd, bcadd((string) $row->usd, '0', 2));
    }

    public function test_dollars_with_more_than_two_decimals_are_priced_and_cut_as_the_same_two(): void
    {
        ConvertRates::set(ConvertRates::USER, 3333);
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        // a spy on the port the cut goes through: the figure handed over, exactly (the earnings column rounds, so it cannot tell 12.34 from 12.349)
        $property = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $saved = $property->getValue();
        $handed = [];
        $calls = $saved;
        $original = $calls['user_earnings.cut']['fn'];
        $calls['user_earnings.cut']['fn'] = function (int $userId, $usd) use (&$handed, $original) {
            $handed[] = $usd;

            return $original($userId, $usd);
        };
        $property->setValue(null, $calls);
        try {
            $priced = app(ChargeRepoService::class)->chargeTo($from, $to, 12.349);
        } finally {
            $property->setValue(null, $saved);
        }

        $this->assertSame(41129, $priced['coins'], 'priced from 12.34');
        $this->assertSame(['12.34'], array_map(fn ($v) => is_string($v) ? $v : sprintf('%.2F', $v), $handed), 'the cut was asked for 12.34, not for the full 12.349');
        $this->assertSame('12.34', $this->cut($from->id));
    }

    public function test_an_agency_transfer_writes_the_price_and_cuts_what_the_floored_coins_cost(): void
    {
        ConvertRates::set(ConvertRates::AGENT, 3333);
        $from = $this->sender();
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $priced = app(ChargeRepoService::class)->chargeToAgency($from, ShippingAgency::findOrFail($agencyId), '1.01');

        $this->assertSame(3366, $priced['coins']);
        $this->assertSame(3366, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame('1.01', $this->cut($from->id));
        $row = Charge::where('user_id', $agencyId)->where('user_type', 'agency')->orderByDesc('id')->firstOrFail();
        $this->assertSame(10000, (int) $row->rate_n);
        $this->assertSame(3333, (int) DB::table('charges')->where('id', $row->id)->value('convert_bp'));
    }

    public function test_the_coin_price_is_read_after_the_sender_row_is_locked(): void
    {
        ConvertRates::set(ConvertRates::USER, 5000);
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        $locked = 0;
        DB::listen(function ($query) use (&$locked) {
            if (stripos($query->sql, 'for update') !== false && stripos($query->sql, '`users`') !== false) {
                $locked++;
            }
        });
        $real = app(CoinRatePort::class);
        $lockedWhenRead = [];
        $this->app->instance(CoinRatePort::class, new class($real, $lockedWhenRead, $locked) implements CoinRatePort {
            public function __construct(private CoinRatePort $real, private array &$seen, private int &$locked)
            {
            }

            public function current(): int
            {
                $this->seen[] = $this->locked;

                return $this->real->current();
            }
        });

        app(ChargeRepoService::class)->chargeTo($from, $to, '2.00');

        $this->assertNotEmpty($lockedWhenRead, 'the price was read');
        foreach ($lockedWhenRead as $locksSoFar) {
            $this->assertGreaterThan(0, $locksSoFar, 'N was read before the sender row was locked');
        }
    }

    public function test_an_agency_transfer_cuts_what_the_floored_coins_cost_not_the_raw_dollars(): void
    {
        ConvertRates::set(ConvertRates::AGENT, 3);   // 3 coins a dollar
        $from = $this->sender();
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $result = app(ChargeRepoService::class)->chargeToAgency($from, ShippingAgency::findOrFail($agencyId), '0.50');

        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), '0.50 x 3 = 1.5 coins, floored to 1');
        $this->assertSame('0.34', $this->cut($from->id), 'one coin costs 0.34 (rounded up to the cent), not the 0.50 that was typed');
        $this->assertSame('0.34', $result['cost'], 'the figure the notice carries is the one that was cut');
    }

    public function test_the_agency_notice_carries_the_dollars_that_were_cut(): void
    {
        ConvertRates::set(ConvertRates::AGENT, 3);
        $from = $this->sender();
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('settings')->updateOrInsert(['key' => 'stop_charge'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'charge_user_to_agent'], ['value' => '1']);
        \Illuminate\Support\Facades\Cache::forget('all_settings');
        $told = [];
        $this->mock(\Modules\PaymentGateways\Services\HostSalaryNotifier::class, function ($mock) use (&$told) {
            $mock->shouldReceive('hostSalary')->once()->withArgs(function ($to, $by, $amount) use (&$told) {
                $told[] = $amount;

                return true;
            });
        });
        $request = new \Illuminate\Http\Request();
        $request->merge(['to_id' => $agencyId, 'usd' => '0.50']);
        $request->setUserResolver(fn () => $from);

        $response = app(\Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class)->chargeToAgency($request);

        $this->assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('0.34', $this->cut($from->id));
        $this->assertSame([0.34], $told, 'the notice says 0.34, the dollars cut, not the 0.50 typed');
    }

    public function test_the_agency_price_is_read_after_the_sender_row_is_locked(): void
    {
        ConvertRates::set(ConvertRates::AGENT, 5000);
        $from = $this->sender();
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $locked = 0;
        DB::listen(function ($query) use (&$locked) {
            if (stripos($query->sql, 'for update') !== false && stripos($query->sql, '`users`') !== false) {
                $locked++;
            }
        });
        $lockedWhenRead = [];
        $this->app->instance(CoinRatePort::class, new class(app(CoinRatePort::class), $lockedWhenRead, $locked) implements CoinRatePort {
            public function __construct(private CoinRatePort $real, private array &$seen, private int &$locked)
            {
            }

            public function current(): int
            {
                $this->seen[] = $this->locked;

                return $this->real->current();
            }
        });

        app(ChargeRepoService::class)->chargeToAgency($from, ShippingAgency::findOrFail($agencyId), '2.00');

        $this->assertNotEmpty($lockedWhenRead);
        $this->assertGreaterThan(0, end($lockedWhenRead), 'the N that is written was read before the sender row was locked');
    }

    public function test_a_transfer_that_buys_no_coin_is_refused_in_words_and_cuts_nothing(): void
    {
        ConvertRates::set(ConvertRates::USER, 1);   // 0.01%: one cent buys no whole coin
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        try {
            app(ChargeRepoService::class)->chargeTo($from, $to, '0.01');
            $this->fail('a transfer that buys no coin was accepted');
        } catch (\Modules\PaymentGateways\Exceptions\ChargePriceRefused $e) {
            $this->assertSame(__('paymentgateways::api_responses.invalid_amount'), $e->getMessage(), 'the refusal keeps its words, not "an error occurred"');
        }

        $this->assertSame('0.00', $this->cut($from->id), 'not a cent was cut against no coin');
        $this->assertSame(0, (int) DB::table('users')->where('id', $to->id)->value('coin_balance'));
    }

    public function test_a_transfer_to_oneself_is_priced_at_the_self_percent_and_to_another_at_the_user_percent(): void
    {
        ConvertRates::set(ConvertRates::SELF, 5000);
        ConvertRates::set(ConvertRates::USER, 3333);
        $from = $this->sender();
        $other = $this->makeUser(['coin_balance' => 0]);

        $toOther = app(ChargeRepoService::class)->chargeTo($from, $other, '2.00');
        $toSelf = app(ChargeRepoService::class)->chargeTo($from, $from, '2.00');

        $this->assertSame(6666, $toOther['coins'], 'another user: the user percent');
        $this->assertSame(10000, $toSelf['coins'], 'oneself: the self percent');
    }

    public function test_a_destination_with_no_percent_is_refused_in_words(): void
    {
        DB::table('settings')->where('key', ConvertRates::key(ConvertRates::USER))->delete();
        \Illuminate\Support\Facades\Cache::forget('all_settings');
        $from = $this->sender();
        $to = $this->makeUser(['coin_balance' => 0]);

        try {
            app(ChargeRepoService::class)->chargeTo($from, $to, '2.00');
            $this->fail('priced with no percent');
        } catch (\Modules\PaymentGateways\Exceptions\ChargePriceRefused $e) {
            $this->assertSame(__('paymentgateways::api_responses.service_unavailable'), $e->getMessage());
        }
        $this->assertSame('0.00', $this->cut($from->id));
    }
}
