<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #348 (voice-room/meow-live-backend#233): admin AgencyController::edit() had
 * ZERO scope check - grid() already filters by Common::filteredAreaIds()
 * during a country/region preview session (session('filter_country_id')),
 * but edit() reached the form for ANY agency id regardless. An operator
 * previewing one country's scope could open (and, since the form posts to
 * the same unguarded update(), edit) an agency belonging to a country they
 * are not supposed to be looking at during that preview.
 *
 * Fixed by dropping the admin's own edit() override so AgencyPortalTrait's
 * edit() (authorizeAgency() -> constrainAgenciesToPortal()) takes over, with
 * constrainAgenciesToPortal() implemented here as the same
 * Common::filteredAreaIds() predicate grid() already uses - so a preview
 * session now gets the identical scope on both screens instead of one being
 * enforced and the other not.
 */
class AdminAgencyPreviewScopeGuardTest extends TestCase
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
            'email'   => 'qa-348-admin-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA 348 Admin',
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
            'name' => 'QA-348-' . uniqid(), 'e_name' => 'QA-348-EN-' . uniqid(), 'status' => '1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertAgency(int $countryId): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-348-AG-' . uniqid(), 'app_owner_id' => null, 'type' => 1,
            'country_id' => $countryId, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_previewing_admin_cannot_open_edit_for_an_agency_outside_the_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $outCountry = $this->insertCountry();
        $foreignAgencyId = $this->insertAgency($outCountry);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies/' . $foreignAgencyId . '/edit');

        $response->assertStatus(404);
    }

    public function test_previewing_admin_can_still_open_edit_for_an_agency_inside_the_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $ownAgencyId = $this->insertAgency($inCountry);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies/' . $ownAgencyId . '/edit');

        $response->assertOk();
    }

    /** Reverse risk: an admin with NO preview filter must not be newly locked out of any agency. */
    public function test_admin_with_no_preview_filter_can_still_edit_any_agency(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgency($countryId);

        $response = $this->get('/admin/agencies/' . $agencyId . '/edit');

        $response->assertOk();
    }
}
