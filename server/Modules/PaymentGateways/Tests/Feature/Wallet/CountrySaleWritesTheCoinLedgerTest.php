<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Country\Entities\CountryAccount;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Every coin movement is in the coin ledger: a country account selling coins to a charge agency (countries.coins down, agencies.coins up, the two
 * shipping_admin_transactions legs) also writes the two legs of the coin ledger, with one transaction id, that sum to zero: the country out, the agency in.
 * Written inside the sale's transaction, so a refused sale (no balance) leaves no ledger line, and a repeated operation key writes none again.
 */
final class CountrySaleWritesTheCoinLedgerTest extends AgencyRegressionTestCase
{
    use ProvisionsAdminRbac;
    use \Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureModels::has('country') || ! Schema::hasTable('shipping_admin_transactions') || ! Schema::hasTable(CoinLedger::TABLE)) {
            $this->markTestSkipped('needs the countries, the sale ledger and the coin ledger');
        }
        config(['wallet.ledger_mode' => 'strict']);
        $this->openEntityStopSwitches();
        Cache::flush();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-csl-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA csl', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function country(int $coins): int
    {
        $row = ['name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'coins' => $coins, 'status' => 1];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return (int) DB::table('countries')->insertGetId($row);
    }

    private function countryAccount(int $countryId): CountryAccount
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-csm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-CSM', 'type' => 'country',
            'country_id' => $countryId, 'di' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return CountryAccount::find($id);
    }

    private function agency(int $countryId): ShippingAgency
    {
        return ShippingAgency::findOrFail($this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 0, 'country_id' => $countryId]));
    }

    private function ledgerRows(int $countryId, int $agencyId)
    {
        return DB::table(CoinLedger::TABLE)->where(fn ($q) => $q->where('account_ref', 'country:' . $countryId)->orWhere(fn ($r) => $r->where('account_kind', 'agency')->where('account_ref', (string) $agencyId)))->orderBy('leg_no')->get();
    }

    public function test_a_country_sale_writes_two_ledger_legs_that_sum_to_zero(): void
    {
        $country = $this->country(1000);
        $seller = $this->countryAccount($country);
        $agency = $this->agency($country);

        $this->assertTrue((new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 300, 'qa-csl-' . uniqid()));

        $rows = $this->ledgerRows($country, (int) $agency->id);
        $this->assertCount(2, $rows, 'one leg out of the country and one into the agency');
        $this->assertSame(0, (int) $rows->sum('amount'), 'the two legs sum to zero');
        $this->assertCount(1, $rows->pluck('txn_id')->unique(), 'one transaction id');
        [$out, $in] = [$rows->firstWhere('leg_no', 1), $rows->firstWhere('leg_no', 2)];
        $this->assertSame('country:' . $country, $out->account_ref);
        $this->assertSame('entity', $out->account_kind);
        $this->assertSame(-300, (int) $out->amount);
        $this->assertSame(700, (int) $out->balance_after, 'the country balance after the sale');
        $this->assertSame('agency', $in->account_kind);
        $this->assertSame((string) $agency->id, $in->account_ref);
        $this->assertSame(300, (int) $in->amount);
        $this->assertSame('transfer', $out->class);
        $this->assertSame('country_sale', $out->reason);
        $this->assertSame((int) $seller->id, (int) $out->actor_admin_id, 'the actor is the selling account');
        $this->assertNull($out->rate_n);
        $this->assertNull($out->usd_value);
    }

    public function test_a_repeated_operation_key_writes_no_second_pair_of_legs(): void
    {
        $country = $this->country(1000);
        $seller = $this->countryAccount($country);
        $agency = $this->agency($country);
        $key = 'qa-csl-' . uniqid();

        $this->assertTrue((new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 100, $key));
        $this->assertFalse((new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 100, $key), 'the second press answers "already applied"');

        $this->assertCount(2, $this->ledgerRows($country, (int) $agency->id), 'still the first pair only');
        $this->assertSame(900, (int) DB::table('countries')->where('id', $country)->value('coins'));
    }

    public function test_a_refused_sale_leaves_no_ledger_line(): void
    {
        $country = $this->country(50);
        $seller = $this->countryAccount($country);
        $agency = $this->agency($country);

        try {
            (new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 300, 'qa-csl-' . uniqid());
            $this->fail('sold more than the country holds');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('balance not enough'), $e->getMessage());
        }

        $this->assertCount(0, $this->ledgerRows($country, (int) $agency->id));
        $this->assertSame(50, (int) DB::table('countries')->where('id', $country)->value('coins'));
    }

    /** the numbers a sale moves, read at once: [country coins, agency coins, shipping_admin_transactions rows of the country, coin ledger rows] */
    private function snapshot(int $country, int $agencyId): array
    {
        return [
            (int) DB::table('countries')->where('id', $country)->value('coins'),
            (int) DB::table('agencies')->where('id', $agencyId)->value('coins'),
            DB::table('shipping_admin_transactions')->where('country_id', $country)->count(),
            $this->ledgerRows($country, $agencyId)->count(),
        ];
    }

    public function test_a_ledger_failure_in_strict_mode_rolls_the_whole_sale_back(): void
    {
        $country = $this->country(1000);
        $seller = $this->countryAccount($country);
        $agency = $this->agency($country);
        $before = $this->snapshot($country, (int) $agency->id);

        // the second leg of the coin ledger cannot be written: the first one is already in, so a sale that goes on would leave half a movement
        $inserts = 0;
        DB::listen(function ($query) use (&$inserts) {
            if (stripos($query->sql, 'insert into `' . CoinLedger::TABLE . '`') !== false && ++$inserts === 2) {
                throw new \RuntimeException('the second ledger leg failed');
            }
        });

        try {
            (new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 300, 'qa-csl-' . uniqid());
            $this->fail('the sale went through although the coin ledger failed in strict mode');
        } catch (\RuntimeException $e) {
            $this->assertSame('the second ledger leg failed', $e->getMessage());
        }

        $this->assertSame(2, $inserts, 'the failure was reached after the first leg was written');
        $this->assertSame($before, $this->snapshot($country, (int) $agency->id), 'the country, the agency, the sale legs and the coin ledger are as they were');
    }

    public function test_a_duplicate_key_found_at_the_sale_leg_leaves_no_ledger_leg_and_moves_nothing(): void
    {
        $country = $this->country(1000);
        $seller = $this->countryAccount($country);
        $agency = $this->agency($country);
        $key = 'qa-csl-' . uniqid();
        $before = $this->snapshot($country, (int) $agency->id);

        // a concurrent press of the same operation wins the race AFTER the "already applied" check and BEFORE this sale writes its own sale leg: its row appears
        // once this sale has written the coin ledger, so the unique key (key, type, sender) is hit at the sale leg (1062)
        $raced = false;
        DB::listen(function ($query) use (&$raced, $key, $seller, $country, $agency) {
            if (! $raced && stripos($query->sql, 'insert into `' . CoinLedger::TABLE . '`') !== false) {
                $raced = true;
                DB::table('shipping_admin_transactions')->insert([
                    'operation_key' => $key, 'type' => \Modules\PaymentGateways\Entities\ShippingAdminTransaction::SALE_OUT, 'operation' => 'sale', 'sender_type' => 'country_manager',
                    'sender_id' => (int) $seller->id, 'receiver_type' => 'shipping_agency', 'receiver_id' => (int) $agency->id, 'coins' => 300, 'before_amount' => 1000,
                    'after_amount' => 700, 'country_id' => $country, 'created_by' => (int) $seller->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->assertFalse((new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 300, $key), 'the duplicate answers "already applied"');

        $this->assertTrue($raced, 'the race was staged');
        $this->assertSame($before, $this->snapshot($country, (int) $agency->id), 'the whole attempt is rolled back: no ledger leg, no coins moved, no sale leg');
    }
}
