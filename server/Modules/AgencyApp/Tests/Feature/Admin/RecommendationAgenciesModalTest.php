<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * /admin/recommendation-agencies lists the users who recommended agencies and, per user, the agencies in a modal and how many infos they have.
 * The page used to ask for each user's agencies one by one (a query per row); it reads them for the page now, and the answer must be the
 * one the per-row code gave: an agency ONCE however many of the user's infos name it, in the AGENCIES' own order (not the order of the
 * infos), and the count column counts the infos.
 */
class RecommendationAgenciesModalTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    public function test_a_user_with_two_infos_for_one_agency_sees_it_once_and_in_agency_order(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rec-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA REC', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');

        $country = $this->fillRow('countries', ['name' => 'QAREC-' . uniqid(), 'e_name' => 'QAREC-EN-' . uniqid(), 'status' => '1']);
        $first = (int) DB::table('agencies')->insertGetId(['name' => 'QAREC-AGENCY-FIRST', 'type' => 1, 'country_id' => $country, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $second = (int) DB::table('agencies')->insertGetId(['name' => 'QAREC-AGENCY-SECOND', 'type' => 1, 'country_id' => $country, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $user = $this->fillRow('users', ['country_id' => $country, 'name' => 'QAREC-user']);

        // the infos name the SECOND agency first, then the first, then the second again
        foreach ([$second, $first, $second] as $agencyId) {
            $this->fillRow('additional_infos', ['user_id' => $user, 'agency_id' => $agencyId, 'status' => 1]);
        }

        $html = $this->get('/admin/recommendation-agencies')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'QAREC-AGENCY-FIRST'), 'an agency named by two infos is listed once');
        $this->assertSame(1, substr_count($html, 'QAREC-AGENCY-SECOND'), 'an agency named by two infos is listed once');
        $this->assertLessThan(strpos($html, 'QAREC-AGENCY-SECOND'), strpos($html, 'QAREC-AGENCY-FIRST'), 'the agencies come in their own order, not the infos\' order');
        $this->assertSame(1, preg_match('~column-count[^>]*>\s*3\s*<~', $html), 'the count column counts the infos (3), duplicates included');
    }
}
