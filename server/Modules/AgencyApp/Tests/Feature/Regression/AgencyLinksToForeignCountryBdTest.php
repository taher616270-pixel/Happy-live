<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Encore\Admin\Form;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgencyController;

/**
 * Owner decision #338 (2026-09-29): the BD is free to work in any country,
 * and an agency may be linked to ANY BD, even one from another country.
 * Region\AgencyController::bdIsInPortalScope() used to refuse a bd_id whose
 * own country fell outside Common::areaIds(); that whereIn is now
 * gone, so only an unresolvable bd_id is refused (RegionTwinGuardsTest
 * item4c covers that half).
 *
 * What this test proves is the other half the coordinator called out
 * explicitly: "keep the agency itself scoped to the portal" - linking a
 * region's agency to a foreign BD must not move the agency's own country_id
 * to that foreign country, or the manager who just saved it would lose it
 * from their own grid the same way #128 did. assignAgencyCountryOnSave()
 * now falls back to the owner's country (or the agency's existing one) for
 * any bd whose country isn't in this region's own set - not just bd_id=0.
 *
 * Owner decision #344 (2026-09-29, merged after this test was written) made
 * the whole region agency screen view-only: update() now refuses with a
 * plain 403 before ever reaching assignAgencyCountryOnSave(), so this test
 * skips rather than erroring - the rule it drives is still real code (kept
 * identical to converge with #344's branch, see AgencyController's own
 * docblock) but unreachable through this controller while #344 stands.
 * RegionWritesOnlyOwnAccountsTest covers "the whole screen refuses" instead.
 */
class AgencyLinksToForeignCountryBdTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'countries', 'regions', 'region_countries'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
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
            'email' => 'qa-flcb-am-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-FLCB-AM', 'type' => 'region',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $amId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-FLCB-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-FLCB-R', 'manager_id' => $amId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['amId' => $amId, 'countryId' => $countryId];
    }

    public function test_region_agency_links_to_a_foreign_country_bd_and_stays_in_the_region(): void
    {
        $ctx = $this->seedRegionManagerWithCountry();

        $foreignCountryId = DB::table('countries')->insertGetId([
            'name' => 'QA-FLCB-FOREIGN-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreignBdId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-flcb-fbd-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-FLCB-FBD', 'type' => 'bd', 'country_id' => $foreignCountryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $owner = $this->makeUser(['country_id' => $ctx['countryId']]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type' => 1,
            'country_id' => $ctx['countryId'],
            'name' => 'QA-FLCB-agency-' . uniqid(),
        ]);

        $admin = $this->makeUser(['country_id' => $ctx['countryId']]);
        Auth::login($admin);
        session(['area_manager_id' => $ctx['amId']]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($ctx['amId']));

        $request = Request::create('/region/agencies/' . $agencyId, 'PUT', [
            'bd_id' => $foreignBdId,
            'name' => 'QA-FLCB-agency-updated',
            'status' => 1,
            'app_owner_id' => $owner->id,
        ]);
        $this->bindRoute($request);

        try {
            $response = app(RegionAgencyController::class)->update($agencyId);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() === 403) {
                $this->markTestSkipped(
                    'owner decision #344: the region agency screen is view-only now, so update() '
                    . 'refuses before ever reaching the BD-country-fallback logic this test drives.'
                );
            }

            throw $e;
        }

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull(
            $response->getSession()?->get('errors'),
            'owner decision #338: linking an agency to a foreign-country BD must succeed.'
        );

        $row = DB::table('agencies')->where('id', $agencyId)->first(['bd_id', 'country_id']);
        $this->assertSame((int) $foreignBdId, (int) $row->bd_id, 'the foreign BD must actually be attached.');
        $this->assertSame(
            (int) $ctx['countryId'],
            (int) $row->country_id,
            'the agency must stay in the region\'s own country, not move to the foreign BD\'s country.'
        );

        $controller = app(RegionAgencyController::class);
        $constrain = new \ReflectionMethod($controller, 'constrainAgenciesToPortal');
        $constrain->setAccessible(true);

        $this->assertTrue(
            $constrain->invoke($controller, \Modules\AgencyApp\Entities\Agency::where('id', $agencyId))->exists(),
            'the manager who just linked the foreign BD must still see the agency in their own scope.'
        );
    }
}
