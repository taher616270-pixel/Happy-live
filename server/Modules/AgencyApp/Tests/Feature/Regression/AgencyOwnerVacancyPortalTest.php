<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up guards (2026-09-01, coordinator review) for two gaps the
 * owner-vacancy fix itself left open:
 *
 *  (1) Shipping agencies (agencies.type = 2) share the exact same
 *      uq_agencies_app_owner_id_type index and SoftDeletes as host
 *      agencies, so DeleteShippingAgencyAction reproduced the identical
 *      permanent-lockout bug. Removed the same way as the host-agency
 *      DeleteAgencyAction family; this test proves the lockout is gone.
 *
 *  (2) Modules/AdminPositions/Country/.../AgencyController and Modules/AdminPositions/Region/.../
 *      AgencyController still had ->rules('required') on app_owner_id in
 *      EDIT mode, so an admin in those portals could never save ANY edit to
 *      a restored, ownerless agency without being forced to assign an owner
 *      right there. Fixed the same way as the main admin panel: required
 *      only on create, with the empty-string -> NULL coercion and a named
 *      duplicate-owner message. While fixing this, found and fixed a real
 *      crash: assigning a new owner to a previously-ownerless agency called
 *      UserHandling::changeUserAgency(null, ...) (originalOwnerId was NULL,
 *      so User::find(null) is null) -- a TypeError, since the method's $user
 *      parameter is not nullable.
 *
 * No row lock / DB::transaction wrapping exists in either portal's
 * update() (unlike Modules\AgencyApp\Http\Controllers\Admin\AgencyController::update()) -- that
 * gap is NOT closed here per explicit instruction (report only, no refactor
 * right now).
 */
class AgencyOwnerVacancyPortalTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'users_joined_agencies'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeBd(array $overrides = []): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'qa-agyp-bd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AGYP-BD',
            'type'       => 'bd',
            'di'         => 0,
            'default'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /** Encore-admin 'administrator' account (bypasses Permission::check). */
    private function loginAsAdministrator(string $type = 'admin', ?int $countryId = null): int
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-agyp-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-AGYP-ADMIN', 'type' => $type, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));

        return $adminId;
    }

    private function bindRoute(Request $request): void
    {
        $request->setRouteResolver(fn() => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    // ---- (1) shipping agency: former owner is no longer locked out --------

    public function test_shipping_agency_former_owner_can_own_another_shipping_agency_after_restore(): void
    {
        $migration = require base_path('Modules/AgencyApp/Database/Migrations/2026_09_01_000000_restore_soft_deleted_agencies_and_vacate_owner.php');

        $formerOwner = $this->makeUser();
        $bd = $this->makeBd();

        // A shipping agency (type=2) soft-deleted the old way: the row still
        // holds app_owner_id, matching the pre-fix bug exactly.
        $oldShippingAgencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 2,
            'bd_id'        => $bd,
        ]);
        DB::table('agencies')->where('id', $oldShippingAgencyId)->update(['deleted_at' => now()]);

        $migration->up();

        $this->assertNull(
            DB::table('agencies')->where('id', $oldShippingAgencyId)->value('app_owner_id'),
            'The restored shipping agency must be ownerless.'
        );

        // The former owner must now be able to own a brand new shipping
        // agency of the same type without hitting uq_agencies_app_owner_id_type.
        $newShippingAgencyId = DB::table('agencies')->insertGetId([
            'name'         => 'QA-SHIP-' . uniqid(),
            'app_owner_id' => $formerOwner->id,
            'type'         => 2,
            'bd_id'        => $bd,
            'is_frozen'    => 0,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $this->assertSame(
            (int) $formerOwner->id,
            (int) DB::table('agencies')->where('id', $newShippingAgencyId)->value('app_owner_id')
        );
    }

    // ---- (2) Country portal: saving an ownerless agency no longer requires an owner ----

    public function test_country_portal_saves_ownerless_agency_without_forcing_an_owner(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        // the acting country ADMIN carries the country (PortalScope reads the admin, not the web-guard user)
        $countryId = DB::table('countries')->insertGetId(['name' => 'QA-AGYP-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-CNTRY-vacant-' . uniqid(),
            'country_id'   => $countryId,
        ]);

        $admin = $this->makeUser();
        Auth::login($admin);
        $this->loginAsAdministrator('country', $countryId);

        $request = Request::create('/country/agencies/' . $agencyId, 'PUT', [
            'bd_id'  => $bd,
            'name'   => 'QA-CNTRY-vacant-updated',
            'status' => 1,
            // app_owner_id intentionally omitted, exactly like a browser
            // submitting the select2 box empty.
        ]);
        $this->bindRoute($request);

        $response = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Editing an ownerless agency without picking an owner must succeed.');

        $row = DB::table('agencies')->where('id', $agencyId)->first();
        $this->assertSame('QA-CNTRY-vacant-updated', $row->name);
        $this->assertNull($row->app_owner_id, 'The agency must remain ownerless.');
    }

    public function test_country_portal_can_assign_owner_to_a_vacant_agency(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $countryId = DB::table('countries')->insertGetId(['name' => 'QA-AGYP-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-CNTRY-assign-' . uniqid(),
            'country_id'   => $countryId,
        ]);

        // the owner of a country's agency is a user of that country (#447 step 3: the owner picker and rule are scoped)
        $newOwner = $this->makeUser(['country_id' => $countryId]);
        $admin = $this->makeUser();
        Auth::login($admin);
        $this->loginAsAdministrator('country', $countryId);

        $request = Request::create('/country/agencies/' . $agencyId, 'PUT', [
            'bd_id'        => $bd,
            'name'         => 'QA-CNTRY-assign-updated',
            'status'       => 1,
            'app_owner_id' => $newOwner->id,
        ]);
        $this->bindRoute($request);

        // Before the fix this hit UserHandling::changeUserAgency(null, 0, 0)
        // -> TypeError, because originalOwnerId is NULL for a vacant agency.
        $response = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Assigning an owner to a vacant seat via the Country portal must succeed.');
        $this->assertSame((int) $newOwner->id, (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'));
    }

    // ---- (2) Region portal: saving an ownerless agency no longer requires an owner ----

    /** @return array{amId:int,countryId:int} */
    private function seedRegionManagerWithCountry(): array
    {
        $amId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-agyp-am-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-AGYP-AM', 'type' => 'region',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $amId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-AGYP-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-AGYP-R', 'manager_id' => $amId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['amId' => $amId, 'countryId' => $countryId];
    }

    /**
     * Owner decision #344 (2026-09-29): the region agency screen is view-only
     * now - editing an ownerless agency (or any agency) through it is
     * refused outright, not just "no owner required". The gap this test
     * guarded (editing an ownerless agency without being forced to pick an
     * owner) is still real and still tested end to end via the Country
     * portal test above; Region simply no longer has a write path to lose
     * that protection through.
     */
    public function test_region_portal_edit_is_refused_even_for_an_ownerless_agency(): void
    {
        foreach (['regions', 'region_countries', 'countries'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $ctx = $this->seedRegionManagerWithCountry();
        $bd = $this->makeBd();

        $agencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $ctx['countryId'],
            'name'         => 'QA-REGN-vacant-' . uniqid(),
        ]);

        $admin = $this->makeUser();
        Auth::login($admin);
        session(['area_manager_id' => $ctx['amId']]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($ctx['amId']));

        $request = Request::create('/region/agencies/' . $agencyId, 'PUT', [
            'bd_id'  => $bd,
            'name'   => 'QA-REGN-vacant-updated',
            'status' => 1,
        ]);
        $this->bindRoute($request);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        try {
            app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController::class)->update($agencyId);
        } finally {
            $row = DB::table('agencies')->where('id', $agencyId)->first();
            $this->assertNotSame('QA-REGN-vacant-updated', $row->name, 'the agency name changed - the screen is view-only now (#344)');
            $this->assertNull($row->app_owner_id, 'The agency must remain ownerless.');
        }
    }
}
