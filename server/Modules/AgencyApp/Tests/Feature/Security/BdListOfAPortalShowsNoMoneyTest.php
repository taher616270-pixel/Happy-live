<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/** Owner 2026-11-05: the country and the region see no money of the app - the BD list of a country or region portal (Karam, 11-12): no earned, balance or cut column. The platform admin keeps it. */
class BdListOfAPortalShowsNoMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /** RED on 4a5fe4d0c6: the BD list showed the BDs' earned, balance and cut */
    public function test_the_bd_list_of_a_portal_shows_no_money(): void
    {
        DB::table('admin_users')->insertGetId(['email' => 'qa-ppm-bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PPM-BD', 'type' => 'bd', 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        $found = [];
        foreach (['country' => '/country/usersBd', 'region' => '/region/user-Bds'] as $type => $uri) {
            $marks = $this->marks($uri, $this->account($type), [__('total proft'), __('current_balance'), __('Cut amount')]);
            if ($marks !== []) {
                $found[$type] = $marks;
            }
        }
        $this->assertSame([], $found, 'money on a portal BD list');
    }
}
