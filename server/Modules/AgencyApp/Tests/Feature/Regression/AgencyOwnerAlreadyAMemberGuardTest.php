<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController as CountryAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgencyController;

/**
 * Guard-unification (s10-agency, 2026-09-29): the Bd portal was the only one
 * of the four agency screens that refused to assign an owner who is already
 * a MEMBER (agency_id set) of a different agency - the sibling "already an
 * OWNER of another agency" check (app_owner_id uniqueness) existed on all
 * four, but "already a plain member elsewhere" only existed on Bd's own
 * addSavingLogic(). Folding Bd into AgencyPortalTrait moved that check into
 * the shared addSavingLogic(), so Country and Region gain it for the first
 * time here - this guard must now hold on save/create through all three
 * portals that route through the trait (Admin still has its own separate
 * addSavingLogic and is out of scope for this pass, see docs/PORTAL-UNIFICATION.md §10).
 */
class AgencyOwnerAlreadyAMemberGuardTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'countries', 'region_countries', 'regions'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeBd(array $overrides = []): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'qa-oamg-bd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-OAMG-BD',
            'type'       => 'bd',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function bindRoute(Request $request): void
    {
        $request->setRouteResolver(fn() => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    public function test_country_portal_rejects_an_owner_who_is_already_a_member_of_another_agency(): void
    {
        $countryId = DB::table('countries')->insertGetId([
            'name' => 'QA-OAMG-C-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bd = $this->makeBd(['default' => 1]);

        $otherAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type' => 1,
            'bd_id' => $bd,
            'country_id' => $countryId,
            'name' => 'QA-OAMG-other-' . uniqid(),
        ]);
        $targetAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type' => 1,
            'bd_id' => $bd,
            'country_id' => $countryId,
            'name' => 'QA-OAMG-target-' . uniqid(),
        ]);

        $candidate = $this->makeUser(['country_id' => $countryId]);
        // Already a plain member (not owner) of the OTHER agency.
        DB::table('users')->where('id', $candidate->id)->update([
            'agency_id' => $otherAgencyId,
            'is_host' => 1,
        ]);

        $admin = $this->makeUser(['country_id' => $countryId]);
        Auth::login($admin);
        $countryAdminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-oamg-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-OAMG-ADMIN', 'type' => 'country', 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $countryAdminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($countryAdminId));

        $request = Request::create('/country/agencies/' . $targetAgencyId, 'PUT', [
            'bd_id' => $bd,
            'name' => 'QA-OAMG-target-updated',
            'status' => 1,
            'app_owner_id' => $candidate->id,
        ]);
        $this->bindRoute($request);

        $response = app(CountryAgencyController::class)->update($targetAgencyId);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $errors = $response->getSession()?->get('errors');
        $this->assertNotNull($errors, 'Assigning a user who is already a member of another agency must fail.');
        $this->assertStringContainsString(
            'already a member of another agency',
            collect($errors->getBag('default')->get('app_owner_id'))->implode(' ')
        );

        $this->assertNull(
            DB::table('agencies')->where('id', $targetAgencyId)->value('app_owner_id'),
            'The rejected save must not have written the candidate as owner.'
        );
    }

}
