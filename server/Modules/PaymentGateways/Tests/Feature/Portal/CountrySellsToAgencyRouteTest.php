<?php

namespace Modules\PaymentGateways\Tests\Feature\Portal;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;
use Tests\TestCase;

/**
 * The door of the country -> charge agency sale: POST /country/shipping-agency/sell. The seller is the signed-in country account (never the
 * request), the agency is read through the country scope, the capability add-switch-coin-recharge is held by the route and not only by the
 * button, a replay of the form's operation key sells once, and the doors of the cancelled position are not there.
 */
class CountrySellsToAgencyRouteTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;
    use OpensEntityStopSwitches;

    protected const FIXTURE = '';
    protected const WRITE_ENV = 'UNUSED';

    protected function setUp(): void
    {
        parent::setUp();
        if (! \Modules\Wallet\Support\EntityLedger::available()) {
            $this->markTestSkipped('needs the Regions feature (the country wallet).');
        }
        $this->cleanWorld(['users']);
        // the country role may sell; sub_country holds the capability too, to prove the account type is judged and not only the capability;
        // the "writer" role holds some write permission so that the view-only gate of the guard does not answer before the controller does
        $this->seedWorld(['country' => ['add-switch-coin-recharge'], 'sub_country' => ['add-switch-coin-recharge'], 'region' => []]);
        $this->openEntityStopSwitches();
        DB::table('countries')->where('id', self::COUNTRY_A)->update(['coins' => 1000]);
    }

    protected function tearDown(): void
    {
        // settings() writes outside the test transaction: leave the retired switch off for whoever runs next
        settings()->set('transfer_salary_reliable_shipping_agency', '0');

        parent::tearDown();
    }

    private function agency(int $country, int $coins = 5): int
    {
        return (int) DB::table('agencies')->insertGetId(['name' => 'qa-sale-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => $coins, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function balances(int $agency): array
    {
        return [(int) DB::table('countries')->where('id', self::COUNTRY_A)->value('coins'), (int) DB::table('agencies')->where('id', $agency)->value('coins'), DB::table('shipping_admin_transactions')->count()];
    }

    public function test_a_country_account_sells_to_an_agency_of_its_country_and_a_replay_sells_once(): void
    {
        $agency = $this->agency(self::COUNTRY_A);
        $key = 'route-' . uniqid();

        $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $agency, 'amount' => 40, 'operation_key' => $key]);
        $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $agency, 'amount' => 40, 'operation_key' => $key]);

        $this->assertSame([960, 45, 2], $this->balances($agency), 'one sale: the country lost 40, the agency got 40, two legs');
        $out = DB::table('shipping_admin_transactions')->where('operation_key', $key)->where('type', 'shipping_sale_out')->first();
        $this->assertSame([976002, 'country_manager', $agency], [(int) $out->sender_id, $out->sender_type, (int) $out->receiver_id], 'the seller is the signed-in account');
    }

    public function test_an_agency_of_another_country_is_not_sold_to(): void
    {
        $foreign = $this->agency(self::COUNTRY_B);

        $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $foreign, 'amount' => 40, 'operation_key' => 'route-' . uniqid()]);

        $this->assertSame([1000, 5, 0], $this->balances($foreign));
    }

    public function test_a_frozen_agency_and_a_host_agency_are_not_sold_to(): void
    {
        $frozen = $this->agency(self::COUNTRY_A);
        DB::table('agencies')->where('id', $frozen)->update(['is_frozen' => 1]);
        $host = (int) DB::table('agencies')->insertGetId(['name' => 'qa-host-' . uniqid(), 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 5, 'country_id' => self::COUNTRY_A, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([$frozen, $host] as $target) {
            $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $target, 'amount' => 40, 'operation_key' => 'route-' . uniqid()]);
        }

        $this->assertSame([1000, 5, 0], $this->balances($frozen));
        $this->assertSame(5, (int) DB::table('agencies')->where('id', $host)->value('coins'));
    }

    public function test_a_sub_account_of_the_country_cannot_sell_even_with_the_capability(): void
    {
        $agency = $this->agency(self::COUNTRY_A);

        $this->as('sub_country_a')->post('/country/shipping-agency/sell', ['target_id' => $agency, 'amount' => 40, 'operation_key' => 'route-' . uniqid()]);

        $this->assertSame([1000, 5, 0], $this->balances($agency));
    }

    public function test_a_country_account_without_the_capability_cannot_sell(): void
    {
        $agency = $this->agency(self::COUNTRY_A);
        $role = (int) DB::table('admin_role_users')->where('user_id', 976002)->value('role_id');
        DB::table('admin_role_permissions')->where('role_id', $role)->delete();
        $this->permit($role, 'edit-qa-other-write'); // a writer, so the guard's view-only gate lets it through to the controller
        \App\Models\Admin::flushAllCachedPermissions();

        $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $agency, 'amount' => 40, 'operation_key' => 'route-' . uniqid()]);

        $this->assertSame([1000, 5, 0], $this->balances($agency));
    }

    public function test_the_wallet_page_select_lists_only_the_agencies_the_account_may_sell_to(): void
    {
        $own = $this->agency(self::COUNTRY_A);
        $frozen = $this->agency(self::COUNTRY_A);
        DB::table('agencies')->where('id', $frozen)->update(['is_frozen' => 1]);
        $foreign = $this->agency(self::COUNTRY_B);
        $host = (int) DB::table('agencies')->insertGetId(['name' => 'qa-host-' . uniqid(), 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 5, 'country_id' => self::COUNTRY_A, 'created_at' => now(), 'updated_at' => now()]);

        $listed = array_column(\App\Support\FeatureCalls::call('charge_agency.sellable', [], DB::table('admin_users')->find(976002)), 'id');

        $this->assertSame([$own], $listed, 'own country, shipping type, not frozen: nothing else');
        $this->assertNotContains($host, $listed);
        $this->assertNotContains($foreign, $listed);
    }

    public function test_an_agency_without_the_trust_mark_is_still_sold_to_and_listed_even_with_the_old_switch_on(): void
    {
        settings()->set('transfer_salary_reliable_shipping_agency', '1');
        $agency = $this->agency(self::COUNTRY_A);
        $this->assertFalse(app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->isGranted($agency), 'control: no mark');

        $listed = array_column(\App\Support\FeatureCalls::call('charge_agency.sellable', [], DB::table('admin_users')->find(976002)), 'id');
        $this->assertContains($agency, $listed, 'trust is a mark: the select lists it');

        $this->as('country_a')->post('/country/shipping-agency/sell', ['target_id' => $agency, 'amount' => 40, 'operation_key' => 'route-' . uniqid()]);

        $this->assertSame([960, 45, 2], $this->balances($agency), 'the sale went through');
    }

    public function test_the_doors_of_the_cancelled_position_are_gone(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('country.shipping.fund'));
        $this->assertNotNull(Route::getRoutes()->getByName('country.shipping.sell'));

        $this->as('country_a')->post('/country/shipping-admin/fund', ['target_id' => 1, 'amount' => 1, 'operation_key' => 'x'])->assertNotFound();
        $this->get('/shippingAdmin/login')->assertNotFound();
        $this->post('/shippingAdmin/wallet/charge', ['target_id' => 1, 'amount' => 1, 'operation_key' => 'x'])->assertNotFound();
    }
}
