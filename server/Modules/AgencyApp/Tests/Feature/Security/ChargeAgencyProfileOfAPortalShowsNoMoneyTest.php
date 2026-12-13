<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/** Owner 2026-11-05: the country and the region see no money of the app - the charge agency profile of a country or region portal (Karam, 11-12): no coin wallet, no sent / received totals, no export button; the exports themselves refuse a portal account. The platform admin keeps it. */
class ChargeAgencyProfileOfAPortalShowsNoMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /** RED on 4a5fe4d0c6: the coin wallet (98,765), the sent / received totals and the export button on both portals */
    public function test_the_charge_agency_profile_of_a_portal_shows_no_money(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-S', 'type' => 2, 'country_id' => $this->country, 'coins' => 98765, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $found = [];
        foreach (['country' => "/country/shipping-agencies/profile/{$agency}", 'region' => "/region/profile-shipping-agency/{$agency}"] as $type => $uri) {
            $marks = $this->marks($uri, $this->account($type), [__('coin shipping agency wallet'), __('Sent Balance'), __('Received Balance'), __('Export to Excel'), '98,765', '98.77K', '98.8K']);
            if ($marks !== []) {
                $found[$type] = $marks;
            }
        }
        $this->assertSame([], $found, 'money on a portal charge agency profile');
    }
    /**
     * Karam's second crawl (A8, A9), RED on 230d8c9e23: the show page of a charge agency printed every column of the row (the coins
     * 98765, the password hash), and every way into its profile listed the agency's charges sent and received with each amount
     * (5551234 coins). The page still opens, with the agency's name on it.
     */
    public function test_no_way_into_a_portal_charge_agency_prints_its_wallet_or_its_charges(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-S2', 'type' => 2, 'country_id' => $this->country, 'coins' => 98765, 'password' => 'QA-PPM-HASH-' . uniqid(), 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $hash = (string) DB::table('agencies')->where('id', $agency)->value('password');
        $charge = ['amount' => '5551234.00', 'amount_type' => 1, 'usd' => '5551.23', 'created_at' => now(), 'updated_at' => now()];
        DB::table('charges')->insert(['charger_id' => $agency, 'charger_type' => 'agency', 'user_id' => 1, 'user_type' => 'user'] + $charge);
        DB::table('charges')->insert(['charger_id' => 1, 'charger_type' => 'country', 'user_id' => $agency, 'user_type' => 'agency'] + $charge);
        $needles = ['98765', '98,765', '98.77K', '98.8K', $hash, '5551234', '5,551,234', '5.55M', '5551.23', '5,551.23', __('Sent Transactions'), __('Received Transactions'), __('Coins Logs')];
        $found = [];
        foreach (['country' => ["/country/charge-agencies/{$agency}", "/country/shipping-agencies/profile/{$agency}", "/country/agencies/profile/{$agency}"], 'region' => ["/region/charge-agencies/{$agency}", "/region/profile-shipping-agency/{$agency}", "/region/profile-agency/{$agency}"]] as $type => $uris) {
            $as = $this->account($type);
            foreach ($uris as $uri) {
                foreach (['', '?tab=charges', '?tab=resived', '?tab=coinsLog'] as $query) {
                    $html = $this->opened($uri . $query, $as);
                    $this->assertStringContainsString('QA-PPM-S2', $html, "{$uri}{$query}: the agency is on the page");
                    $marks = array_values(array_filter($needles, fn ($n) => str_contains($html, (string) $n)));
                    if ($marks !== []) {
                        $found[$uri . $query] = $marks;
                    }
                }
            }
        }
        $this->assertSame([], $found, 'money on a portal charge agency page');
    }

    /** the platform admin keeps the wallet on the show page, and the charges with their amounts on the profile */
    public function test_the_platform_admin_keeps_the_charge_agency_money(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-S3', 'type' => 2, 'country_id' => $this->country, 'coins' => 98765, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charges')->insert(['charger_id' => $agency, 'charger_type' => 'agency', 'user_id' => 1, 'user_type' => 'user', 'amount' => '5551234.00', 'amount_type' => 1, 'usd' => '5551.23', 'created_at' => now(), 'updated_at' => now()]);
        $admin = $this->account('employee', wildcard: true);
        $this->assertStringContainsString('98765', (string) $this->actingAs($admin, 'admin')->get("/admin/charge-agencies/{$agency}")->assertOk()->getContent());
        $this->assertStringContainsString('5,551,234', (string) $this->actingAs($admin, 'admin')->get("/admin/shipping-agencies/profile/{$agency}?tab=charges")->assertOk()->getContent());
    }

    /** a guard, green on 4a5fe4d0c6 too: the charge agencies' exports refuse a portal account even holding the wildcard (the button is gone now) */
    public function test_the_money_exports_refuse_a_portal_account(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-X', 'type' => 2, 'country_id' => $this->country, 'coins' => 1, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['country', 'region'] as $type) {
            $as = $this->account($type, wildcard: true);
            foreach (['/charge-agency-export-report', "/download-charge-agency/{$agency}", "/download-charge-agency-transactions/{$agency}"] as $uri) {
                // X-Requested-With: a refusal of the panel's own permission check exits the process inside Pjax
                $this->assertSame(403, $this->actingAs($as, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($uri)->getStatusCode(), "{$type} {$uri}");
            }
        }
    }
}
