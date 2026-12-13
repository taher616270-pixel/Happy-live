<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Mariam's review of 1.8.27: the portals' agency profile (AgencyPortalTrait::profile) had no test of its month. A month that is not one is
 * dropped with a word to the manager, and the page's month caches are keyed with the checked numbers: month=04 is month 4, one key.
 */
class PortalAgencyProfileMonthTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $agency;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        Cache::flush();
        Cache::put('host_agency', 1);
        Cache::put('agencies', 1);
        config(['auth.defaults.guard' => 'admin']);

        $country = (int) DB::table('countries')->insertGetId(['name' => 'PM-' . uniqid(), 'e_name' => 'pm' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = (int) DB::table('users')->insertGetId([
            'name' => 'PM-OWNER', 'uid' => random_int(10000000, 99999999), 'country_id' => $country, 'agency_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->agency = (int) DB::table('agencies')->insertGetId(['name' => 'PM-HOST', 'type' => 1, 'country_id' => $country, 'app_owner_id' => $owner, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $this->agency]);

        $manager = Admin::findOrFail(DB::table('admin_users')->insertGetId([
            'email' => 'pm_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pm', 'type' => 'country', 'country_id' => $country,
            'created_at' => now(), 'updated_at' => now(),
        ]));
        // the role that holds '*': a refusal inside Pjax exit()s the run; the portal's scope still applies to the account
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs($manager, 'admin');
    }

    public function test_the_portal_profile_keys_its_caches_with_the_checked_month(): void
    {
        $this->get("/country/agencies/profile/{$this->agency}?tab=targets&month=04&year=2026")->assertOk();

        $this->assertTrue(Cache::has("agency_{$this->agency}_stars_4_2026"));
        $this->assertFalse(Cache::has("agency_{$this->agency}_stars_04_2026"), 'no second key for the same month');
        $this->assertFalse(session()->has('error'), 'a real month is no error');
    }

    public function test_the_portal_profile_drops_a_month_that_is_not_one_with_a_word(): void
    {
        $this->get("/country/agencies/profile/{$this->agency}?tab=targets&month=13&year=2026")->assertOk();

        $this->assertTrue(session()->has('error'), 'the manager is told');
        $this->assertFalse(request()->has('month'), 'and no reader below reads it');
        $this->assertTrue(Cache::has("agency_{$this->agency}_stars_" . now()->month . '_2026'), "this month's board of the year asked");
    }

    /** the portal page reads its uid, pages and tab back into its forms: uid[]=, tab[]= or a page that is not one is dropped, not a 500 */
    public function test_the_portal_profile_answers_a_filter_that_is_not_text(): void
    {
        foreach (['?uid[]=1', '?members_page[]=1', '?tab=targets&target_page=x', '?tab[]=x', '?tab[]=targets&tab[]=charges'] as $q) {
            $html = (string) $this->get("/country/agencies/profile/{$this->agency}{$q}")->assertOk()->getContent();
            $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, $q);
        }
    }
}
