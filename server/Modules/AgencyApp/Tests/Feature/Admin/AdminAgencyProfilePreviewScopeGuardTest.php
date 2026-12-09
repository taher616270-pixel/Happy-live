<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #348 batch 2, step 2 (profile()): same shape as edit()'s gap closed in
 * batch 1 (AdminAgencyPreviewScopeGuardTest) - profile() had ZERO scope
 * check, for either the Agency lookup or its ShippingAgency fallback, so a
 * previewing operator could open any agency's (or shipping agency's) full
 * profile - members/charges/salaries/gift logs - by id regardless of the
 * preview scope.
 *
 * Fixed with a lightweight constrainAgenciesToPortal()->exists() gate BEFORE
 * the cached lookup, not inside it: profile() caches under a fixed
 * "agency_{$id}_v2" key shared by every portal (AgencyPortalTrait's own
 * profile()/addSavedLogic() use the identical key), so scoping inside the
 * cached closure would leak the first (possibly unscoped) admin's cached
 * result to every later, more-scoped preview session that hits the same id.
 * The existence check runs on every request and is not cached.
 */
class AdminAgencyProfilePreviewScopeGuardTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin agency screen needs the MySQL schema.');
        }

        Cache::put('host_agency', 1);
    }

    private function signInAsAdministrator(): int
    {
        DB::table('admin_users')->where('id', 1)->delete();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-348b-p-admin-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA 348b Profile Admin',
            'type'       => 'employee',
            'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-348b-P-' . uniqid(), 'e_name' => 'QA-348b-P-EN-' . uniqid(), 'status' => '1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param int $type 1 = host agency, 2 = shipping agency - both rows in the same `agencies` table. */
    private function insertAgency(int $countryId, int $type = 1): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-348b-P-AG-' . uniqid(), 'app_owner_id' => null, 'type' => $type,
            'country_id' => $countryId, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_previewing_admin_cannot_open_a_host_agency_profile_outside_the_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $foreignAgencyId = $this->insertAgency($this->insertCountry(), 1);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies/profile/' . $foreignAgencyId);

        $response->assertStatus(404);
    }

    public function test_previewing_admin_can_still_open_a_host_agency_profile_inside_the_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $ownAgencyId = $this->insertAgency($inCountry, 1);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies/profile/' . $ownAgencyId);

        $response->assertOk();
    }

    public function test_previewing_admin_cannot_open_a_shipping_agency_profile_outside_the_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $foreignShippingAgencyId = $this->insertAgency($this->insertCountry(), 2);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies/profile/' . $foreignShippingAgencyId);

        $response->assertStatus(404);
    }

    public function test_admin_with_no_preview_filter_can_still_open_any_agency_profile(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgency($countryId, 1);

        $response = $this->get('/admin/agencies/profile/' . $agencyId);

        $response->assertOk();
    }
}
