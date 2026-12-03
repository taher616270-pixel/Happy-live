<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;

/** The country -> charge agency sale in the coin engine: the country freeze (a missing switch reads as frozen), the credit ceiling, the leg of a failed sale, and an operation key that belongs to its seller (review 2026-11-03, kept after the position between country and agency was cancelled 2026-11-05). */
class ShippingLayerWalletEngineTest extends AgencyRegressionTestCase
{
    private const KEY = 'country_entity_stop_charge';

    private function stopSwitch(?string $value): void
    {
        \Cache::forget(self::KEY);
        \Cache::forget('settings.' . self::KEY);
        if ($value === null) {
            DB::table('settings')->where('key', self::KEY)->delete();
        } else {
            DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }
        \Cache::forget(self::KEY);
        \Cache::forget('settings.' . self::KEY);
    }

    protected function tearDown(): void
    {
        \Cache::forget(self::KEY);
        \Cache::forget('settings.' . self::KEY);
        parent::tearDown();
    }

    /** a country account with its own country row holding $coins */
    private function seller(int $coins): object
    {
        $country = DB::table('countries')->insertGetId(['name' => 'MGW-' . uniqid(), 'e_name' => 'MGW', 'status' => 1, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'mgw-cty-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'MGW-CTY', 'type' => 'country',
            'country_id' => $country, 'parent_id' => 0, 'di' => 0, 'is_frozen_wallet' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('admin_users')->find($id);
    }

    private function agency(object $seller, int $coins): ShippingAgency
    {
        return ShippingAgency::find($this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'country_id' => $seller->country_id, 'coins' => $coins]));
    }

    private function svc(): ShippingAgencyCoinsEngine
    {
        return new ShippingAgencyCoinsEngine();
    }

    private function countryCoins(object $seller): int
    {
        return (int) DB::table('countries')->where('id', $seller->country_id)->value('coins');
    }

    private function coins(int $id): string
    {
        return (string) DB::table('agencies')->where('id', $id)->value('coins');
    }

    // M0 control
    public function test_m0_control_the_sale_moves_coins_when_the_switch_is_off(): void
    {
        $this->stopSwitch('0');
        $s = $this->seller(100);
        $a = $this->agency($s, 0);

        $this->assertTrue($this->svc()->sellToAgency($s, $a, 40, 'mgw-' . uniqid()));
        $this->assertSame(60, $this->countryCoins($s));
        $this->assertSame('40', $this->coins($a->id));
    }

    // M1 the country freeze: engaged = nothing moves
    public function test_m1_the_stop_switch_on_refuses_the_sale_and_moves_nothing(): void
    {
        $this->stopSwitch('1');
        $s = $this->seller(100);
        $a = $this->agency($s, 0);

        try {
            $this->svc()->sellToAgency($s, $a, 40, 'mgw-' . uniqid());
            $this->fail('the sale went through a stopped country');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('paymentgateways::api_responses.freez_charge'), $e->getMessage());
        }
        $this->assertSame(100, $this->countryCoins($s));
        $this->assertSame('0', $this->coins($a->id));
        $this->assertSame(0, ShippingAdminTransaction::where('sender_id', $s->id)->count());
    }

    // M1b the switch row missing is read as stopped (fail closed)
    public function test_m1b_a_missing_stop_switch_refuses_the_sale(): void
    {
        $this->stopSwitch(null);
        $s = $this->seller(100);
        $a = $this->agency($s, 0);

        try {
            $this->svc()->sellToAgency($s, $a, 40, 'mgw-' . uniqid());
            $this->fail('the sale went through with no switch row');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('paymentgateways::api_responses.freez_charge'), $e->getMessage());
        }
        $this->assertSame(100, $this->countryCoins($s));
    }

    // M2 the operation key belongs to the seller: another seller using the same key is not "already processed"
    public function test_m2_one_sellers_operation_key_does_not_swallow_another_sellers_sale(): void
    {
        $this->stopSwitch('0');
        $s1 = $this->seller(100);
        $s2 = $this->seller(100);
        $ag1 = $this->agency($s1, 0);
        $ag2 = $this->agency($s2, 0);
        $key = 'shared-key-' . uniqid();

        $this->assertTrue($this->svc()->sellToAgency($s1, $ag1, 10, $key));
        $applied = $this->svc()->sellToAgency($s2, $ag2, 10, $key);

        $this->assertTrue($applied, 'the second seller sale was silently reported as already processed');
        $this->assertSame('10', $this->coins($ag2->id));
    }

    // M3 the credit bound holds on the sale path
    public function test_m3_a_sale_past_the_ceiling_is_refused(): void
    {
        $this->stopSwitch('0');
        $s = $this->seller(100);
        $a = $this->agency($s, 0);
        DB::table('agencies')->where('id', $a->id)->update(['coins' => '8999999999999999995']);

        try {
            $this->svc()->sellToAgency($s, $a, 20, 'mgw-' . uniqid());
            $this->fail('credit went past MAX_COINS');
        } catch (\RuntimeException $e) {
            $this->assertTrue(true);
        }
        $this->assertSame(100, $this->countryCoins($s));
        $this->assertSame('8999999999999999995', $this->coins($a->id));
    }

    // M4 a failed sale leaves no ledger leg behind
    public function test_m4_an_insufficient_sale_writes_no_leg(): void
    {
        $this->stopSwitch('0');
        $s = $this->seller(5);
        $a = $this->agency($s, 0);
        $key = 'mgw-' . uniqid();

        try {
            $this->svc()->sellToAgency($s, $a, 40, $key);
        } catch (\RuntimeException $e) {
        }
        $this->assertSame(0, ShippingAdminTransaction::where('operation_key', $key)->count());
        $this->assertSame(5, $this->countryCoins($s));
    }
}
