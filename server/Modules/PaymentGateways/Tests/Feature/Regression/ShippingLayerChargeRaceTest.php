<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * MONEY. Two REAL processes at the same instant (committed rows, no transaction wrapper) selling from ONE country wallet whose balance
 * covers only one of the two sales: the balance is read under the row lock, so exactly one sale lands and the country never goes
 * negative. Needs the suite to be the only run on its database.
 */
class ShippingLayerChargeRaceTest extends TestCase
{
    use OpensEntityStopSwitches;

    private const WORKER = 'Modules/PaymentGateways/Tests/Support/shipping_charge_race_worker.php';

    private array $admins = [];

    private array $countries = [];

    private array $agencies = [];

    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        $this->openEntityStopSwitches();
    }

    protected function tearDown(): void
    {
        DB::table('shipping_admin_transactions')->whereIn('sender_id', $this->admins)->delete();
        DB::table('agencies')->whereIn('id', $this->agencies)->delete();
        DB::table('admin_users')->whereIn('id', $this->admins)->delete();
        DB::table('countries')->whereIn('id', $this->countries)->delete();
        DB::table('users')->whereIn('id', $this->owners)->delete();
        parent::tearDown();
    }

    /** @return array{int, int} country account id, country id */
    private function countryWith(int $coins): array
    {
        $country = (int) DB::table('countries')->insertGetId(['name' => 'RACE-' . uniqid(), 'e_name' => 'RACE', 'status' => 1, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
        $this->countries[] = $country;
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'race-cty-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'RACE-CTY', 'type' => 'country',
            'country_id' => $country, 'parent_id' => 0, 'di' => 0, 'is_frozen_wallet' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admins[] = $id;

        return [$id, $country];
    }

    private function agency(int $country): int
    {
        $owner = (int) DB::table('users')->insertGetId(['name' => 'race-owner', 'uid' => (string) random_int(10_000_000, 99_999_999), 'created_at' => now(), 'updated_at' => now()]);
        $this->owners[] = $owner;
        $id = (int) DB::table('agencies')->insertGetId(['name' => 'race-ag-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $country, 'app_owner_id' => $owner, 'created_at' => now(), 'updated_at' => now()]);
        $this->agencies[] = $id;

        return $id;
    }

    /** @return list<string> */
    private function answers(array $round): array
    {
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($round[$side]['timed_out'], "worker {$side} hung: " . $round[$side]['stderr']);
        }

        return [trim($round['a']['out']), trim($round['b']['out'])];
    }

    public function test_two_sales_at_once_from_a_balance_that_covers_one_land_once(): void
    {
        for ($i = 0; $i < 2; $i++) {
            [$account, $country] = $this->countryWith(100);
            $first = $this->agency($country);
            $second = $this->agency($country);

            $rounds = TwoProcessRace::run(base_path(self::WORKER), [$account, $first, 70, 'race-' . uniqid()], [$account, $second, 70, 'race-' . uniqid()], rounds: 1, options: ['ready' => true]);
            $answers = $this->answers($rounds[0]);
            sort($answers);

            $this->assertSame('sold', $answers[1], 'exactly one of the two sales lands: ' . json_encode($answers));
            $this->assertStringStartsWith('refused:', $answers[0], json_encode($answers));
            $this->assertSame(30, (int) DB::table('countries')->where('id', $country)->value('coins'), 'the country is debited once, never below zero');
            $this->assertSame(70, (int) DB::table('agencies')->whereIn('id', [$first, $second])->sum('coins'), 'the agencies got 70 in all');
            $this->assertSame(1, ShippingAdminTransaction::where('sender_id', $account)->where('type', ShippingAdminTransaction::SALE_OUT)->count());
        }
    }

    public function test_the_same_key_twice_at_once_sells_once(): void
    {
        [$account, $country] = $this->countryWith(100);
        $agency = $this->agency($country);
        $key = 'race-same-' . uniqid();

        $rounds = TwoProcessRace::run(base_path(self::WORKER), [$account, $agency, 40, $key], [$account, $agency, 40, $key], rounds: 1, options: ['ready' => true]);
        $answers = $this->answers($rounds[0]);
        sort($answers);

        $this->assertSame(['already', 'sold'], $answers);
        $this->assertSame(60, (int) DB::table('countries')->where('id', $country)->value('coins'));
        $this->assertSame(40, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
    }
}
