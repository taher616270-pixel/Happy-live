<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Country\Entities\CountryAccount;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Helpers\ShippingScopeHelper;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * The chain admin -> country -> charge agency, walked from the first link: the agency is made in the admin panel form (never with a
 * country_id written by hand), and a country account then really sells coins to it. The sale needs the agency in the seller's own
 * country, so an agency made without a country could never be sold to.
 */
final class ChargeAgencyMadeInThePanelIsSellableTest extends AgencyRegressionTestCase
{
    use ProvisionsAdminRbac;
    use \Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureModels::has('country') || ! Schema::hasTable('shipping_admin_transactions')) {
            $this->markTestSkipped('needs the profile (the countries) and the sale ledger');
        }
        $this->openEntityStopSwitches();
        Cache::flush();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-cam-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA cam', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function country(int $coins = 0, int $status = 1): int
    {
        $row = ['name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'coins' => $coins, 'status' => $status];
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
            'email' => 'qa-cm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-CM', 'type' => 'country',
            'country_id' => $countryId, 'di' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return CountryAccount::find($id);
    }

    public function test_the_create_form_asks_for_the_country_and_refuses_an_agency_without_one(): void
    {
        $owner = $this->makeUser();
        $form = (string) $this->get('/admin/charge-agency/create')->getContent();
        $this->assertStringContainsString('name="country_id"', $form, 'the create form has the country field');

        $this->post('/admin/charge-agency', ['name' => 'QA no country', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid]);
        $this->assertNull(ShippingAgency::where('app_owner_id', $owner->id)->first(), 'no country, no agency');

        $this->post('/admin/charge-agency', ['name' => 'QA bad country', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => 987654321]);
        $this->assertNull(ShippingAgency::where('app_owner_id', $owner->id)->first(), 'a country that does not exist is refused too');

        $this->post('/admin/charge-agency', ['name' => 'QA off country', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => $this->country(0, 0)]);
        $this->assertNull(ShippingAgency::where('app_owner_id', $owner->id)->first(), 'a switched-off country is refused too');
    }

    public function test_the_edit_form_refuses_to_blank_the_country(): void
    {
        $country = $this->country();
        $agency = ShippingAgency::find($this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 2, 'country_id' => $country]));

        $this->put('/admin/charge-agency/' . $agency->id, ['name' => 'QA renamed', 'app_owner_id' => $agency->app_owner_id, 'app_owner_id_uid' => (string) User::find($agency->app_owner_id)->uid, 'country_id' => '']);

        $this->assertSame($country, (int) DB::table('agencies')->where('id', $agency->id)->value('country_id'), 'the country stays');
    }

    public function test_an_agency_made_in_the_panel_is_sold_coins_by_its_country_and_only_by_it(): void
    {
        $country = $this->country(1000);
        $other = $this->country(1000);
        $owner = $this->makeUser();

        $this->post('/admin/charge-agency', ['name' => 'QA made in panel', 'app_owner_id' => $owner->id, 'app_owner_id_uid' => $owner->uid, 'country_id' => $country]);

        $agency = ShippingAgency::where('app_owner_id', $owner->id)->first();
        $this->assertNotNull($agency, 'the agency was made by the form');
        $this->assertSame($country, (int) $agency->country_id, 'with the country the admin picked');

        $seller = $this->countryAccount($country);
        $this->assertNotNull(ShippingScopeHelper::sellableAgency($seller, $agency->id), 'its own country may sell to it');
        $this->assertNull(ShippingScopeHelper::sellableAgency($this->countryAccount($other), $agency->id), 'another country may not');

        $this->assertTrue((new ShippingAgencyCoinsEngine())->sellToAgency($seller, $agency, 300, 'qa-cam-' . uniqid()));
        $this->assertSame(700, (int) DB::table('countries')->where('id', $country)->value('coins'), 'the country wallet paid');
        $this->assertSame(300, (int) DB::table('agencies')->where('id', $agency->id)->value('coins'), 'the agency was credited');
    }
}
