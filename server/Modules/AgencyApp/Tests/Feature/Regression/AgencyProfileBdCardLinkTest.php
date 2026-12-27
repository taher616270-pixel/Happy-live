<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The BD card of an agency profile linked to `{portal}/user-Bds/{id}` for every portal. Only the platform admin and the region have
 * a BD page under that name: the country portal's is `usersBd` and the BD portal has none, so the card of a country manager's agency
 * opened a 404, and an agency with no BD linked to the bare list. The card now links to the page the portal really has, and is not a
 * link where there is none.
 */
class AgencyProfileBdCardLinkTest extends RegressionTestCase
{
    private int $countryId;
    private int $bdId;
    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agencies', 'admin_users', 'countries', 'regions', 'region_countries'] as $table) {
            if (! \Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
        // the region and country portals are routes of admin_positions, the BD page is bd's, and the agency profile reads the charge
        // agencies (Modules\PaymentGateways ChargeAgency grants): agencies alone does not declare them, so the test names what it needs
        foreach (['AgencyApp', 'Bd', 'AdminPositions', 'PaymentGateways'] as $module) {
            if (! \Nwidart\Modules\Facades\Module::has($module) || ! \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                $this->markTestSkipped("needs the {$module} module installed and on (the agency profile of the region and country portals, its BD card and the charge-agency grants)");
            }
        }
        if (! \App\Support\FeatureSwitch::ownerOn('bd')) {
            $this->markTestSkipped('needs the bd and agencies features installed and open');
        }

        $this->countryId = DB::table('countries')->insertGetId(['name' => 'QA-BDC-' . uniqid(), 'e_name' => 'QA-BDC-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $this->bdId = $this->admin('bd', ['country_id' => $this->countryId, 'default' => 0]);
        $this->agencyId = $this->agency($this->bdId);
    }

    public function test_the_region_agency_bd_card_opens_the_bd_page(): void
    {
        $this->signInRegion(['show-agency', 'browse-agency', 'browse-Bds', 'show-Bds', 'member-switch-agencies']);

        $href = $this->bdCardHref('/region/profile-agency/' . $this->agencyId);

        $this->assertSame(url('region/user-Bds/' . $this->bdId), $href);
        $this->assertSame(200, $this->get($href)->getStatusCode());
    }

    public function test_the_country_agency_bd_card_opens_the_bd_page_the_country_has(): void
    {
        $this->signInCountry(['show-agency', 'browse-agency', 'browse-Bds', 'show-Bds', 'member-switch-agencies']);

        $href = $this->bdCardHref('/country/agencies/profile/' . $this->agencyId);

        $this->assertSame(url('country/usersBd/' . $this->bdId), $href, 'the country portal names its BD page usersBd, not user-Bds (that link was a 404)');
        $this->assertSame(200, $this->get($href)->getStatusCode());
    }

    public function test_an_agency_with_no_bd_has_a_card_that_is_not_a_link(): void
    {
        $noBd = $this->agency(0);
        $this->signInRegion(['show-agency', 'browse-agency', 'browse-Bds', 'show-Bds', 'member-switch-agencies']);

        $this->assertNull($this->bdCardHref('/region/profile-agency/' . $noBd));
    }

    public function test_a_region_cannot_open_the_bd_of_another_region_through_the_link(): void
    {
        $otherCountry = DB::table('countries')->insertGetId(['name' => 'QA-BDC-' . uniqid(), 'e_name' => 'QA-BDC-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $foreignBd = $this->admin('bd', ['country_id' => $otherCountry, 'default' => 0]);
        $this->signInRegion(['show-agency', 'browse-agency', 'browse-Bds', 'show-Bds', 'member-switch-agencies']);

        $this->assertSame(404, $this->get('/region/user-Bds/' . $foreignBd)->getStatusCode());
    }

    private function bdCardHref(string $profileUrl): ?string
    {
        $response = $this->get($profileUrl);
        $this->assertSame(200, $response->getStatusCode(), 'the agency profile opens');

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $response->getContent());
        $xpath = new \DOMXPath($dom);
        // the BD card is the card whose heading is the BD title; a link card is an <a class="pnl-card">
        $cards = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " pnl-card ")][.//*[contains(@class, "fa-headset")]]');
        $this->assertSame(1, $cards->length, 'one BD card on the page');
        $card = $cards->item(0);

        return $card->nodeName === 'a' ? $card->getAttribute('href') : null;
    }

    private function agency(int $bdId): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-BDC-AG-' . uniqid(), 'type' => 1, 'country_id' => $this->countryId, 'bd_id' => $bdId, 'coins' => 0, 'phone' => '1000', 'phone_code' => '+20',
            'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(string $type, array $extra = []): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-bdc-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-BDC-' . strtoupper($type), 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ] + $extra);
    }

    private function signInRegion(array $slugs): void
    {
        $id = $this->admin('region');
        $region = DB::table('regions')->insertGetId(['name' => 'QA-BDC-REGION-' . uniqid(), 'manager_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $this->countryId, 'created_at' => now(), 'updated_at' => now()]);
        $this->grant($id, 'region', $slugs);
    }

    private function signInCountry(array $slugs): void
    {
        $id = $this->admin('country', ['country_id' => $this->countryId]);
        $this->grant($id, 'country', $slugs);
    }

    private function grant(int $adminId, string $roleType, array $slugs): void
    {
        $roleId = $this->adminRoleId('qa-bdc-' . $roleType . '-' . uniqid(), ['name' => 'QA BDC ' . $roleType]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::find($adminId), 'admin');
    }
}
