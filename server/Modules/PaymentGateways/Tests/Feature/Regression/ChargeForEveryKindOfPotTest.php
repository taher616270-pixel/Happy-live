<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\ConvertRates;
use Modules\Wallet\Support\DollarPots;

/**
 * One execution of "dollars to coins" for every kind of payer (the host, the BD...): the payer is cut from ITS dollar pot (DollarPots), the coins are priced by the one
 * price, the coin ledger holds the dollars leg (usd_to_coin) and the coins against it (mint_dollar, the user still sees app_charge), and a payer that cannot pay writes nothing.
 * The "BD" here is a stand-in kind whose pot is the wallet row of a user the test owns, registered the way a feature registers its own.
 */
class ChargeForEveryKindOfPotTest extends AgencyRegressionTestCase
{
    private const KIND = 'qapot';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['users_wallets', 'charges', CoinLedger::TABLE] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("`{$table}` missing in the test DB.");
            }
        }
        config(['wallet.ledger_mode' => 'strict']);
        ConvertRates::set(ConvertRates::USER, 8000);
        ConvertRates::set(ConvertRates::AGENT, 5000);
        DollarPots::register(
            self::KIND,
            fn (int $id): bool => DB::table('users_wallets')->where('user_id', $id)->lockForUpdate()->value('id') !== null,
            'payment_gateways',
            null,
            function (int $id): string {
                // a LOCKING read: a plain one reads the snapshot of the transaction, taken before this one waited for the lock
                $row = DB::table('users_wallets')->where('user_id', $id)->lockForUpdate()->first(['balance', 'cut_amount']);

                return bcsub((string) $row->balance, (string) $row->cut_amount, 2);
            },
            fn (int $id, string $usd) => DB::table('users_wallets')->where('user_id', $id)->update(['cut_amount' => DB::raw('cut_amount + ' . $usd)]),
        );
    }

    protected function tearDown(): void
    {
        DollarPots::flush();
        parent::tearDown();
    }

    /** the owner of the pot (a person with a dollar wallet) and the person who presses the button (he has no earnings at all) */
    private function people(string $potBalance): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        DB::table('users_wallets')->insert(['user_id' => $owner->id, 'balance' => $potBalance, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $actor = $this->makeUser(['coin_balance' => 0]);
        Auth::login($actor);

        return [$owner, $actor];
    }

    private function potCut(int $id): string
    {
        return bcadd((string) DB::table('users_wallets')->where('user_id', $id)->value('cut_amount'), '0', 2);
    }

    public function test_a_payer_of_another_kind_is_cut_from_its_pot_and_the_ledger_holds_both_legs(): void
    {
        [$owner, $actor] = $this->people('50.00');
        $to = $this->makeUser(['coin_balance' => 0]);

        DB::beginTransaction();
        $priced = app(ChargeRepoService::class)->chargeFor(self::KIND, (int) $owner->id, $actor, $to, '10.00');
        DB::commit();

        $this->assertSame(80000, $priced['coins']);
        $this->assertSame('10.00', $this->potCut((int) $owner->id), 'the pot was cut');
        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $actor->id)->count(), 'the person who pressed was not cut anything');
        $this->assertSame(80000, (int) DB::table('users')->where('id', $to->id)->value('coin_balance'));
        $charge = DB::table('charges')->where('charger_id', $actor->id)->first();
        $this->assertSame(80000, (int) $charge->amount);
        $this->assertSame(8000, (int) $charge->convert_bp);

        $key = 'usd_to_coin:' . self::KIND . ':charge:' . $charge->id;
        $dollars = DB::table(CoinLedger::TABLE)->where('idempotency_key', $key)->get();
        $this->assertCount(1, $dollars, 'the dollars leg of the payer is in the ledger under the key of the charge');
        $this->assertSame(self::KIND, $dollars[0]->account_kind);
        $this->assertSame(-100000, (int) $dollars[0]->amount, 'ten dollars out of the payer, in 1/10000');
        $coins = DB::table(CoinLedger::TABLE)->where('idempotency_key', $key . ':coin')->get();
        $this->assertCount(1, $coins, 'the coins against it');
        $this->assertSame(80000, (int) $coins[0]->amount);
        $this->assertSame('app_charge', (string) DB::table('user_coin_logs')->where('user_id', $to->id)->value('type'), 'the user still sees app_charge');
    }

    public function test_a_payer_that_cannot_pay_writes_nothing(): void
    {
        [$owner, $actor] = $this->people('5.00');
        $to = $this->makeUser(['coin_balance' => 0]);

        DB::beginTransaction();
        try {
            app(ChargeRepoService::class)->chargeFor(self::KIND, (int) $owner->id, $actor, $to, '10.00');
            $this->fail('a payer holding 5.00 paid 10.00');
        } catch (\Exception $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->assertSame('0.00', $this->potCut((int) $owner->id));
        $this->assertSame(0, (int) DB::table('users')->where('id', $to->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('charges')->where('charger_id', $actor->id)->count());
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'like', 'usd_to_coin:' . self::KIND . ':%')->count());
    }

    public function test_a_kind_nobody_registered_cannot_pay(): void
    {
        [, $actor] = $this->people('5.00');
        $to = $this->makeUser(['coin_balance' => 0]);

        $this->expectException(\Exception::class);
        app(ChargeRepoService::class)->chargeFor('nokind', 1, $actor, $to, '1.00');
    }

    public function test_the_host_keeps_his_own_cut_and_the_ledger_holds_his_conversion_too(): void
    {
        $host = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($host->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::login($host);
        $to = $this->makeUser(['coin_balance' => 0]);

        app(ChargeRepoService::class)->chargeTo($host->fresh(), $to, '10.00');

        $charge = DB::table('charges')->where('charger_id', $host->id)->first();
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'usd_to_coin:user:charge:' . $charge->id)->count());
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'usd_to_coin:user:charge:' . $charge->id . ':coin')->count());
    }

    public function test_a_charge_agency_receiver_also_has_the_dollars_leg(): void
    {
        [$owner, $actor] = $this->people('50.00');
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        DB::beginTransaction();
        $priced = app(ChargeRepoService::class)->chargeToAgencyFor(self::KIND, (int) $owner->id, $actor, ShippingAgency::findOrFail($agencyId), '10.00');
        DB::commit();

        $this->assertSame(50000, $priced['coins']);
        $this->assertSame('10.00', $this->potCut((int) $owner->id));
        $this->assertSame(50000, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $charge = DB::table('charges')->where('charger_id', $actor->id)->first();
        $this->assertSame(1, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'usd_to_coin:' . self::KIND . ':charge:' . $charge->id)->count());
    }

    public function test_the_price_is_read_after_the_person_who_presses_is_locked(): void
    {
        [$owner, $actor] = $this->people('50.00');
        $to = $this->makeUser(['coin_balance' => 0]);

        $locked = 0;
        DB::listen(function ($query) use (&$locked) {
            if (stripos($query->sql, 'for update') !== false && stripos($query->sql, '`users`') !== false) {
                $locked++;
            }
        });
        $real = app(\App\Contracts\CoinRate::class);
        $seen = [];
        $this->app->instance(\App\Contracts\CoinRate::class, new class($real, $seen, $locked) implements \App\Contracts\CoinRate {
            public function __construct(private \App\Contracts\CoinRate $real, private array &$seen, private int &$locked)
            {
            }

            public function current(): int
            {
                $this->seen[] = $this->locked;

                return $this->real->current();
            }
        });

        DB::beginTransaction();
        app(ChargeRepoService::class)->chargeFor(self::KIND, (int) $owner->id, $actor, $to, '2.00');
        DB::commit();

        $this->assertNotEmpty($seen, 'the price was read');
        foreach ($seen as $locksSoFar) {
            $this->assertGreaterThan(0, $locksSoFar, 'the price was read before the row of the person who presses was locked');
        }
    }

    public function test_with_the_coin_ledger_off_the_coins_are_added_once_the_dollars_are_cut_and_nothing_is_in_the_ledger(): void
    {
        config(['wallet.ledger_mode' => CoinLedger::MODE_OFF]);
        [$owner, $actor] = $this->people('50.00');
        $to = $this->makeUser(['coin_balance' => 0]);

        DB::beginTransaction();
        $priced = app(ChargeRepoService::class)->chargeFor(self::KIND, (int) $owner->id, $actor, $to, '10.00');
        DB::commit();

        $this->assertSame(80000, $priced['coins']);
        $this->assertSame(80000, (int) DB::table('users')->where('id', $to->id)->value('coin_balance'), 'the coins are added, once');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $to->id)->count(), 'one coin log line');
        $this->assertSame('app_charge', (string) DB::table('user_coin_logs')->where('user_id', $to->id)->value('type'));
        $this->assertSame('10.00', $this->potCut((int) $owner->id), 'the dollars are cut');
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'like', 'usd_to_coin:' . self::KIND . ':%')->count(), 'the ledger is off: no line');
    }

    public function test_a_host_cannot_name_another_person_as_the_payer(): void
    {
        $victim = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($victim->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $victim->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attacker = $this->makeUser(['coin_balance' => 0]);
        \Modules\Wallet\Services\UserWalletService::storeTransaction($attacker->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $attacker->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'db' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::login($attacker);

        try {
            app(ChargeRepoService::class)->chargeFor('user', (int) $victim->id, $attacker, $attacker, '10.00');
            $this->fail('a person made another the payer of his own transfer');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('his own', $e->getMessage());
        }

        $this->assertSame('0.00', bcadd((string) DB::table('user_target_earnings')->where('user_id', $victim->id)->value('cut_amount'), '0', 2), 'the earnings of the victim were not cut');
        $this->assertSame('0.00', bcadd((string) DB::table('users_wallets')->where('user_id', $victim->id)->value('cut_amount'), '0', 2), 'the wallet of the victim was not cut');
        $this->assertSame(0, (int) DB::table('users')->where('id', $attacker->id)->value('coin_balance'), 'the attacker got no coins');
        $this->assertSame(0, DB::table('charges')->where('charger_id', $attacker->id)->count());
    }

    public function test_nobody_may_name_an_agency_as_the_payer(): void
    {
        [, $actor] = $this->people('5.00');
        $to = $this->makeUser(['coin_balance' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);

        $this->expectException(\LogicException::class);
        app(ChargeRepoService::class)->chargeFor('agency', $agencyId, $actor, $to, '1.00');
    }
}
