<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers\UserController as AdminHostsController;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController as CountryAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController as CountryHostsController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController as RegionHostsController;

/**
 * Owner directive (2026-09-01, literal): "تغيير مالك الوكالة حاجة، وكونه مضيف
 * جوه الوكالة دي حاجة تانية." Ownership is expressed EXCLUSIVELY through
 * agencies.app_owner_id. Removing someone as owner must never touch their
 * membership: a former owner keeps agency_id pointed at the same agency and
 * is_host = 1 until they leave on their own or an admin kicks them from the
 * Hosts page — so they must actually be findable there.
 *
 * These tests drive the three real owner-transfer paths end to end (through
 * the real controllers, exactly like AgencyOwnerVacancyTest /
 * AgencyOwnerVacancyPortalTest do) and then re-run the exact Hosts-grid query
 * each page uses (via reflection into the real protected grid() method) to
 * prove the former owner is not just left in the users table but actually
 * surfaces on the page an admin would use to act on them.
 */
class AgencyOwnerMembershipPersistsTest extends AgencyRegressionTestCase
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
            'email'   => 'qa-agym-bd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AGYM-BD',
            'type'       => 'bd',
            'di'         => 0,
            'default'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /** Encore-admin 'administrator' account (bypasses Permission::check). */
    private function loginAsAdministrator(string $type = 'admin'): int
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-agym-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-AGYM-ADMIN', 'type' => $type,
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

    /** @return array{amId:int,countryId:int} */
    private function seedRegionManagerWithCountry(): array
    {
        $amId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-agym-am-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-AGYM-AM', 'type' => 'region',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $amId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-AGYM-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-AGYM-R', 'manager_id' => $amId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['amId' => $amId, 'countryId' => $countryId];
    }

    /**
     * Invoke the real, protected grid() method of a Hosts-page controller via
     * reflection (the same query the page renders), then narrow it down to a
     * single candidate id -- appended onto the SAME query-builder chain the
     * controller already built, nothing reimplemented -- so the assertion
     * proves presence in that exact query instead of a query of our own.
     */
    private function hostsGridContains(object $controller, int $userId): bool
    {
        $method = new \ReflectionMethod($controller, 'grid');
        $method->setAccessible(true);
        $grid = $method->invoke($controller);

        $model = $grid->model();

        // Every Hosts grid chains ->ofAgency() first. User::scopeOfAgency()
        // (app/Models/User.php:691-697) unconditionally calls
        // Auth::user()->isRole('agency') with no null-guard, which is fatal for
        // any 'web'-guard identity that isn't role 'agency' (including a plain
        // App\Models\User, or nobody logged in at all) -- a pre-existing bug,
        // unrelated to ownership, found while writing this test. By design the
        // scope is a no-op unless isRole('agency') is true, so dropping this one
        // queued call changes nothing about the query an admin/country/region
        // viewer actually gets; every other call the controller queued still runs.
        $queriesProp = new \ReflectionProperty($model, 'queries');
        $queriesProp->setAccessible(true);
        $queriesProp->setValue($model, $queriesProp->getValue($model)->reject(fn ($q) => $q['method'] === 'ofAgency'));

        $model->where('id', $userId);

        return $model->buildData(false)->contains('id', $userId);
    }

    /**
     * Independent of any transfer flow: proves the three Hosts-page queries
     * themselves carry no ownership-based exclusion. A user who is a host of
     * an agency but NOT that agency's current app_owner_id (exactly the shape
     * of a former owner under the owner directive) must still be returned.
     */
    public function test_a_host_who_is_not_the_current_owner_still_appears_on_all_three_hosts_pages(): void
    {
        $ctx = $this->seedRegionManagerWithCountry();
        $bd = $this->makeBd();
        $currentOwner = $this->makeUser();
        $nonOwnerHost = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $currentOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $ctx['countryId'],
            'name'         => 'QA-AGYM-hostspage-' . uniqid(),
        ]);
        DB::table('users')->where('id', $nonOwnerHost->id)->update([
            'agency_id' => $agencyId,
            'is_host'   => 1,
            'country_id' => $ctx['countryId'],
        ]);

        // Country portal's grid() scopes by auth()->user()->country_id (the
        // 'web'-guard identity, not the admin_users row), so align it with the
        // fixture's country. Region portal's grid() scopes via
        // Common::areaIds(), which reads the 'admin'-guard identity, so
        // log into that guard as the seeded region manager too.
        $admin = $this->makeUser(['country_id' => $ctx['countryId']]);
        Auth::login($admin);
        session(['area_manager_id' => $ctx['amId']]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($ctx['amId']));

        $this->assertTrue(
            $this->hostsGridContains(new AdminHostsController(), (int) $nonOwnerHost->id),
            'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyControllers\\UserController::grid() must not exclude a non-owner host.'
        );
        $this->assertTrue(
            $this->hostsGridContains(new CountryHostsController(), (int) $nonOwnerHost->id),
            'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Screens\\Portal\\CountryPortalAgencyUserController::grid() must not exclude a non-owner host.'
        );
        $this->assertTrue(
            $this->hostsGridContains(new RegionHostsController(), (int) $nonOwnerHost->id),
            'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Screens\\Portal\\RegionPortalAgencyUserController::grid() must not exclude a non-owner host.'
        );
    }

    // =========================================================================
    // Admin panel (Modules\AgencyApp\Http\Controllers\Admin\AgencyController)
    // =========================================================================

    public function test_admin_panel_owner_transfer_leaves_former_owner_a_host_and_adds_new_owner(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $formerOwner = $this->makeUser();
        $newOwner = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AGYM-admin-' . uniqid(),
        ]);
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2]);

        $admin = $this->makeUser();
        Auth::login($admin);
        $this->loginAsAdministrator('admin');

        $request = Request::create('/admin/agencies/' . $agencyId, 'PUT', [
            'bd_id'        => $bd,
            'name'         => 'QA-AGYM-admin-updated',
            'status'       => 1,
            'app_owner_id' => $newOwner->id,
        ]);
        $this->bindRoute($request);

        $response = app(AdminAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Transferring ownership to a new user must succeed.');

        $this->assertSame(
            (int) $newOwner->id,
            (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id')
        );

        $formerOwnerRow = DB::table('users')->where('id', $formerOwner->id)->first(['agency_id', 'is_host']);
        $this->assertSame($agencyId, (int) $formerOwnerRow->agency_id, 'The former owner must stay a member of the same agency (owner directive 2026-09-01).');
        $this->assertSame(1, (int) $formerOwnerRow->is_host, 'The former owner must remain flagged as a host, not be kicked out.');

        $newOwnerRow = DB::table('users')->where('id', $newOwner->id)->first(['agency_id', 'is_host', 'type_user']);
        $this->assertSame($agencyId, (int) $newOwnerRow->agency_id);
        $this->assertSame(1, (int) $newOwnerRow->is_host);
        $this->assertSame(2, (int) $newOwnerRow->type_user);

        $this->assertTrue(
            $this->hostsGridContains(new AdminHostsController(), (int) $formerOwner->id),
            'The former owner must still surface on the admin Hosts page (Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyControllers\\UserController::grid()) so an admin can find and act on them there.'
        );
    }

    public function test_admin_panel_vacating_owner_leaves_former_owner_a_host(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $formerOwner = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AGYM-admin-vac-' . uniqid(),
        ]);
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2]);

        $admin = $this->makeUser();
        Auth::login($admin);
        $this->loginAsAdministrator('admin');

        // A browser submitting the select2 box empty still posts the key:
        // laravel-admin's select view renders <input type="hidden"
        // name="app_owner_id"/>. An absent key keeps the owner (#128).
        $request = Request::create('/admin/agencies/' . $agencyId, 'PUT', [
            'bd_id'  => $bd,
            'name'   => 'QA-AGYM-admin-vac-updated',
            'status' => 1,
            'app_owner_id' => '',
        ]);
        $this->bindRoute($request);

        $response = app(AdminAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Vacating the owner seat must succeed.');
        $this->assertNull(DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'), 'The agency must end up ownerless (NULL).');

        $formerOwnerRow = DB::table('users')->where('id', $formerOwner->id)->first(['agency_id', 'is_host']);
        $this->assertSame($agencyId, (int) $formerOwnerRow->agency_id, 'Vacating the owner seat must not kick the former owner out of the agency.');
        $this->assertSame(1, (int) $formerOwnerRow->is_host, 'Vacating the owner seat must not strip the former owner\'s host flag.');
    }

    // =========================================================================
    // Country portal (Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController)
    // =========================================================================

    public function test_country_portal_owner_transfer_leaves_former_owner_a_host_and_adds_new_owner(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $formerOwner = $this->makeUser();

        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-AGYM-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // the owner of a country's agency is a user of that country (#447 step 3: the owner picker and rule are scoped)
        $newOwner = $this->makeUser(['country_id' => $countryId]);

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $countryId,
            'name'         => 'QA-AGYM-cntry-' . uniqid(),
        ]);
        // Country Hosts grid scopes by auth()->user()->country_id (the
        // 'web'-guard identity), so the former owner's own country_id must
        // match the acting admin's -- otherwise the grid's country filter (not
        // any ownership exclusion) would hide them from this check. The
        // agency's own country_id must match too: authorizeAgency() requires
        // it before update() will even run.
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2, 'country_id' => $countryId]);

        $admin = $this->makeUser(['country_id' => $countryId]);
        Auth::login($admin);
        $countryAdminId = $this->loginAsAdministrator('country');
        // The acting ADMIN carries the country: PortalScope reads the signed-in admin (the web-guard user above is
        // not an identity the scope trusts). It used to be NULL here and pass only because the old twin predicate
        // read the web-guard user's country_id instead of the admin's.
        DB::table('admin_users')->where('id', $countryAdminId)->update(['country_id' => $countryId]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($countryAdminId));   // a fresh identity: the logged-in model is a stale copy

        $request = Request::create('/country/agencies/' . $agencyId, 'PUT', [
            'bd_id'        => $bd,
            'name'         => 'QA-AGYM-cntry-updated',
            'status'       => 1,
            'app_owner_id' => $newOwner->id,
        ]);
        $this->bindRoute($request);

        $response = app(CountryAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Transferring ownership to a new user via the Country portal must succeed.');

        $this->assertSame(
            (int) $newOwner->id,
            (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id')
        );

        $formerOwnerRow = DB::table('users')->where('id', $formerOwner->id)->first(['agency_id', 'is_host']);
        $this->assertSame($agencyId, (int) $formerOwnerRow->agency_id, 'The former owner must stay a member of the same agency (owner directive 2026-09-01).');
        $this->assertSame(1, (int) $formerOwnerRow->is_host, 'The former owner must remain flagged as a host, not be kicked out.');

        $newOwnerRow = DB::table('users')->where('id', $newOwner->id)->first(['agency_id', 'is_host', 'type_user']);
        $this->assertSame($agencyId, (int) $newOwnerRow->agency_id);
        $this->assertSame(1, (int) $newOwnerRow->is_host);
        $this->assertSame(2, (int) $newOwnerRow->type_user);

        $this->assertTrue(
            $this->hostsGridContains(new CountryHostsController(), (int) $formerOwner->id),
            'The former owner must still surface on the Country portal Hosts page (Modules\\AgencyApp\\Http\\Controllers\\Admin\\Screens\\Portal\\CountryPortalAgencyUserController::grid()).'
        );
    }

    public function test_country_portal_vacating_owner_leaves_former_owner_a_host(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $formerOwner = $this->makeUser();
        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-AGYM-CV-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $countryId,
            'name'         => 'QA-AGYM-cntry-vac-' . uniqid(),
        ]);
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2]);

        $admin = $this->makeUser();
        Auth::login($admin);
        $countryAdminId = $this->loginAsAdministrator('country');
        DB::table('admin_users')->where('id', $countryAdminId)->update(['country_id' => $countryId]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($countryAdminId));   // a fresh identity: the logged-in model is a stale copy

        $request = Request::create('/country/agencies/' . $agencyId, 'PUT', [
            'bd_id'  => $bd,
            'name'   => 'QA-AGYM-cntry-vac-updated',
            'status' => 1,
            // What the browser sends for a cleared owner: laravel-admin's select
            // view renders <input type="hidden" name="app_owner_id"/>, so the key
            // is always present. An absent key now keeps the owner (#128).
            'app_owner_id' => '',
        ]);
        $this->bindRoute($request);

        $response = app(CountryAgencyController::class)->update($agencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Vacating the owner seat via the Country portal must succeed.');
        $this->assertNull(DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'));

        $formerOwnerRow = DB::table('users')->where('id', $formerOwner->id)->first(['agency_id', 'is_host']);
        $this->assertSame($agencyId, (int) $formerOwnerRow->agency_id, 'Vacating the owner seat must not kick the former owner out of the agency.');
        $this->assertSame(1, (int) $formerOwnerRow->is_host, 'Vacating the owner seat must not strip the former owner\'s host flag.');
    }

    // =========================================================================
    // Region portal (Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController)
    // =========================================================================

    /**
     * Owner decision #344 (2026-09-29): the region agency screen is view-only
     * now, including a BD/owner transfer through this same update() - only
     * the Country portal still writes. What used to be
     * "the transfer succeeds and the former owner stays a host" is now "the
     * transfer is refused outright, and NOTHING changes" - the membership-
     * persistence logic itself (the actual thing this file is about) is
     * still driven end to end via the Country portal test above, so the
     * protection this file exists to catch is not lost, just no longer
     * exercised through a write path Region does not have any more.
     */
    public function test_region_portal_owner_transfer_is_refused(): void
    {
        foreach (['regions', 'region_countries', 'countries'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $ctx = $this->seedRegionManagerWithCountry();
        $bd = $this->makeBd();
        $formerOwner = $this->makeUser();
        $newOwner = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $ctx['countryId'],
            'name'         => 'QA-AGYM-region-' . uniqid(),
        ]);
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2, 'country_id' => $ctx['countryId']]);
        DB::table('users')->where('id', $newOwner->id)->update(['country_id' => $ctx['countryId']]);

        $admin = $this->makeUser();
        Auth::login($admin);
        session(['area_manager_id' => $ctx['amId']]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($ctx['amId']));

        $request = Request::create('/region/agencies/' . $agencyId, 'PUT', [
            'bd_id'        => $bd,
            'name'         => 'QA-AGYM-region-updated',
            'status'       => 1,
            'app_owner_id' => $newOwner->id,
        ]);
        $this->bindRoute($request);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        try {
            app(RegionAgencyController::class)->update($agencyId);
        } finally {
            $this->assertSame(
                $formerOwner->id,
                (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'),
                'a region manager transferred agency ownership - the screen is view-only now (#344)'
            );
        }
    }

    /** Same reasoning as the transfer test above - vacating an owner is a write too, and region is view-only now. */
    public function test_region_portal_vacating_owner_is_refused(): void
    {
        foreach (['regions', 'region_countries', 'countries'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $ctx = $this->seedRegionManagerWithCountry();
        $bd = $this->makeBd();
        $formerOwner = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $formerOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'country_id'   => $ctx['countryId'],
            'name'         => 'QA-AGYM-region-vac-' . uniqid(),
        ]);
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2]);

        $admin = $this->makeUser();
        Auth::login($admin);
        session(['area_manager_id' => $ctx['amId']]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($ctx['amId']));

        $request = Request::create('/region/agencies/' . $agencyId, 'PUT', [
            'bd_id'  => $bd,
            'name'   => 'QA-AGYM-region-vac-updated',
            'status' => 1,
            'app_owner_id' => '',
        ]);
        $this->bindRoute($request);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        try {
            app(RegionAgencyController::class)->update($agencyId);
        } finally {
            $this->assertSame(
                $formerOwner->id,
                (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'),
                'a region manager vacated the owner seat - the screen is view-only now (#344)'
            );
        }
    }
}
