<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController;

/**
 * Cross-tenant escalation guard for the Country portal (owner report,
 * 2026-09-01): Modules/AdminPositions/Country/.../CountryPortalAgencyController::edit()/update() had no
 * tenant check at all -- unlike the sibling Modules/Region controller's
 * authorizeAgency() -- so a country-portal admin could PUT /country/agencies/{id}
 * for ANY agency id, including one belonging to a different country, and
 * reassign its owner. Fixed by adding an authorizeAgency($id) to the Country
 * controller, scoped by Auth::user()->country_id vs agencies.country_id --
 * the exact same source the controller's own grid()/profile() already use --
 * mirroring Region\AgencyController::authorizeAgency() (which scopes by
 * Common::areaIds() instead, since an area manager owns several
 * countries).
 *
 * Real path, real permissions: this drives the actual CountryPortalAgencyController::update()
 * through a real bound Request, with a real admin_users row logged in on
 * both guards the request pipeline actually uses -- Encore's admin guard
 * (Permission::check()/Admin::user()) and Illuminate's default guard
 * (Auth::user(), which AuthenticateWeb repoints to the 'admin' guard on a
 * real HTTP request via config(['auth.defaults.guard' => 'admin']); logging
 * the same Admin model in on both guards here reproduces that end state
 * without needing to run the middleware stack) -- not mocking authorizeAgency
 * or the query it runs.
 */
class CountryAgencyTenantIsolationTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'countries', 'users_joined_agencies'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeBd(int $countryId): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => 'qa-cati-bd-' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'QA-CATI-BD',
            'type' => 'bd',
            'country_id' => $countryId,
            'default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A country-portal admin (type=country) scoped to $countryId, on both guards. */
    private function loginCountryAdmin(int $countryId): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cati-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CATI-ADMIN', 'type' => 'country', 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = Admin::find($adminId);

        // Encore's guard: Permission::check()/Admin::user()->can('*') inside
        // MainController::update()/edit().
        \Encore\Admin\Facades\Admin::guard()->login($admin);
        // Illuminate's default guard: authorizeAgency()'s Auth::user()->country_id,
        // the same facade call grid()/profile() already scope by.
        Auth::login($admin);

        return $admin;
    }

    private function bindRoute(Request $request): void
    {
        $request->setRouteResolver(fn() => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    public function test_country_admin_cannot_update_agency_in_another_country(): void
    {
        $ownCountry = DB::table('countries')->insertGetId(['name' => 'QA-CATI-OWN-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $otherCountry = DB::table('countries')->insertGetId(['name' => 'QA-CATI-OTHER-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        $bd = $this->makeBd($otherCountry);
        $foreignAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type' => 1,
            'bd_id' => $bd,
            'country_id' => $otherCountry,
            'name' => 'QA-CATI-foreign-' . uniqid(),
        ]);

        $this->loginCountryAdmin($ownCountry);

        $request = Request::create('/country/agencies/' . $foreignAgencyId, 'PUT', [
            'bd_id' => $bd,
            'name' => 'QA-CATI-hijacked',
            'status' => 1,
        ]);
        $this->bindRoute($request);

        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('Agency not found');

        app(CountryPortalAgencyController::class)->update($foreignAgencyId);
    }

    public function test_country_admin_can_update_agency_in_own_country(): void
    {
        $ownCountry = DB::table('countries')->insertGetId(['name' => 'QA-CATI-OWN2-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        $bd = $this->makeBd($ownCountry);
        $agencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type' => 1,
            'bd_id' => $bd,
            'country_id' => $ownCountry,
            'name' => 'QA-CATI-own-' . uniqid(),
        ]);

        $this->loginCountryAdmin($ownCountry);

        $request = Request::create('/country/agencies/' . $agencyId, 'PUT', [
            'bd_id' => $bd,
            'name' => 'QA-CATI-own-updated',
            'status' => 1,
        ]);
        $this->bindRoute($request);

        $response = app(CountryPortalAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'A country admin must be able to update an agency inside their own country.');
        $this->assertSame('QA-CATI-own-updated', DB::table('agencies')->where('id', $agencyId)->value('name'));
    }

    public function test_country_admin_cannot_edit_agency_in_another_country(): void
    {
        $ownCountry = DB::table('countries')->insertGetId(['name' => 'QA-CATI-EOWN-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $otherCountry = DB::table('countries')->insertGetId(['name' => 'QA-CATI-EOTHER-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        $bd = $this->makeBd($otherCountry);
        $foreignAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type' => 1,
            'bd_id' => $bd,
            'country_id' => $otherCountry,
            'name' => 'QA-CATI-edit-foreign-' . uniqid(),
        ]);

        $this->loginCountryAdmin($ownCountry);

        $request = Request::create('/country/agencies/' . $foreignAgencyId . '/edit', 'GET');
        $this->bindRoute($request);

        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('Agency not found');

        app(CountryPortalAgencyController::class)->edit($foreignAgencyId, new \Encore\Admin\Layout\Content());
    }
}
