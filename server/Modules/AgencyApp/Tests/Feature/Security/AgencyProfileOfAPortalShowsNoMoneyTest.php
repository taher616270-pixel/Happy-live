<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/** Owner 2026-11-05: the country and the region see no money of the app - the agency profile of a country or region portal (Karam, 11-12): no header earnings, no members' Earnings column, no charges and earnings tabs, no dollar target. The platform admin keeps it. */
class AgencyProfileOfAPortalShowsNoMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /** RED on 4a5fe4d0c6: the charges tab and the earnings tab (55.5, net earnings, USD) on both portals */
    public function test_the_agency_profile_of_a_portal_shows_no_money(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-A', 'type' => 1, 'country_id' => $this->country, 'coins' => 4321, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_target_earnings')->insert(['agency_id' => $agency, 'earning_usd' => '55.5000', 'cut_amount' => '0', 'month' => (int) now()->month, 'year' => (int) now()->year, 'created_at' => now(), 'updated_at' => now()]);
        $found = [];
        foreach (['country' => "/country/agencies/profile/{$agency}", 'region' => "/region/profile-agency/{$agency}"] as $type => $base) {
            $as = $this->account($type);
            foreach (['earnings', 'charges', 'members', 'targets'] as $tab) {
                $marks = $this->marks("{$base}?tab={$tab}", $as, ['55.5', __('net earnings'), __('Charge History'), '>' . __('USD') . '<', __('Agency Rate')]);
                if ($marks !== []) {
                    $found["{$type}:{$tab}"] = $marks;
                }
            }
        }
        $this->assertSame([], $found, 'money on a portal agency profile');
    }

    /**
     * RED on 6437d8ae54 (Karam's crawl on 1.7.16): the agency's stars and heroes boards carried each member's EXP - the coin value of the
     * gifts received or sent (6,606) - on every portal. The portal keeps the boards, ranked, with no number; the platform admin keeps the EXP.
     */
    public function test_the_stars_and_heroes_of_a_portal_carry_no_gift_value(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-STARS', 'type' => 1, 'country_id' => $this->country, 'coins' => 0, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $member = fn (string $name) => (int) DB::table('users')->insertGetId(['name' => $name, 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->country, 'agency_id' => $agency, 'is_host' => 1, 'type_user' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $star = $member('QA-PPM-STAR');
        $hero = $member('QA-PPM-HERO');
        foreach (['6601', '5'] as $price) {
            DB::table('gift_logs')->insert(['giftId' => 1, 'giftName' => 'g', \Modules\Gifts\Support\GiftLedger\LedgerNames::OWNER_COLUMN => $hero, 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $hero, 'receiver_id' => $star, 'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now()]);
        }
        $found = [];
        foreach (['country' => "/country/agencies/profile/{$agency}", 'region' => "/region/profile-agency/{$agency}"] as $type => $base) {
            $as = $this->account($type);
            foreach (['', '?tab=members', '?tab=targets', '?tab=requests'] as $query) {
                $html = $this->opened($base . $query, $as);
                if ($query === '?tab=targets') {
                    $this->assertStringContainsString('QA-PPM-STAR', $html, "{$type}: the stars board lists the member");
                    $this->assertStringContainsString('QA-PPM-HERO', $html, "{$type}: the heroes board lists the member");
                }
                $marks = array_values(array_filter(['6,606', '6606', '6.61K', '6.6K'], fn ($n) => str_contains($html, $n)));
                if ($marks !== []) {
                    $found[$type . $query] = $marks;
                }
            }
        }
        $this->assertSame([], $found, 'the gifts\' coin value on a portal agency profile');

        $admin = $this->account('employee', wildcard: true);
        $this->assertStringContainsString('6,606 EXP', (string) $this->actingAs($admin, 'admin')->get("/admin/agencies/profile/{$agency}?tab=targets")->assertOk()->getContent());
    }

    /** RED on 40929911db: an account that may open no tab of the profile (browse and show only) got a 500 - the money tabs were the only ones it had */
    public function test_an_account_that_may_open_no_tab_still_gets_the_profile(): void
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-PPM-NOTAB', 'type' => 1, 'country_id' => $this->country, 'coins' => 0, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-ppm-notab-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PPM notab', 'type' => 'country',
            'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-ppm-notab-' . uniqid(), ['name' => 'QA PPM notab']);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-agency', 'show-agency', 'charge-history-switch-agencies', 'earnings-transfer-switch-agencies'] as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        \App\Models\Admin::flushAllCachedPermissions();

        $response = $this->actingAs(\App\Models\Admin::findOrFail($id), 'admin')->get("/country/agencies/profile/{$agency}");
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('QA-PPM-NOTAB', (string) $response->getContent());
        $this->assertStringNotContainsString(__('Charge History'), (string) $response->getContent());
    }
}
