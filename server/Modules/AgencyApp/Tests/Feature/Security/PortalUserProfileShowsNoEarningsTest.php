<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/**
 * Owner 2026-11-05: the country and the region see no money of the app - the user profile of a portal (Karam's crawl 11-12, A12): the
 * earnings tab printed a host's USD earnings, its withdrawals and its net. No tab, and no body whatever the URL names.
 */
class PortalUserProfileShowsNoEarningsTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /** RED on a3376290c1: both portals drew the earnings tab and, on ?tab=earnings, the 4,321.50 USD of the row */
    public function test_a_portal_user_profile_has_no_earnings_tab(): void
    {
        $user = (int) DB::table('users')->insertGetId(['name' => 'QA-PUE-HOST', 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->country, 'is_host' => 1, 'type_user' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_target_earnings')->insert([
            'user_id' => $user, 'user_agency_id' => 0, 'earning_usd' => '4321.5000', 'agency_earning_usd' => '765.2500', 'cut_amount' => '12.7500', 'hours' => '10/10', 'days' => '5/5',
            'month' => (int) now()->month, 'year' => (int) now()->year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $needles = ['4321.5', '4,321.5', '765.25', '12.75', 'href="?tab=earnings"', 'id="earnings-tab"'];
        $found = [];
        foreach (['country' => '/country/users/profile/', 'region' => '/region/users/profile/'] as $type => $prefix) {
            $as = $this->account($type);
            foreach (['', '?tab=earnings'] as $query) {
                $html = $this->opened($prefix . $user . $query, $as);
                $this->assertStringContainsString('QA-PUE-HOST', $html, "{$type}{$query}: the user is on the page");
                $marks = array_values(array_filter($needles, fn ($n) => str_contains($html, $n)));
                if ($marks !== []) {
                    $found[$type . $query] = $marks;
                }
            }
        }
        $this->assertSame([], $found, 'earnings on a portal user profile');
        // the old name of the tab no longer redirects to it: the page opens on its first tab
        $this->assertStringNotContainsString('4321.5', (string) $this->actingAs($this->account('country'), 'admin')->get('/country/users/profile/' . $user . '?tab=salary')->assertOk()->getContent());
    }
}
