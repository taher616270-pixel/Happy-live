<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\ChargeAgency;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * SUPERSEDED by owner decision #344 (2026-09-29), same as
 * ShippingAgencyHookRootFixTest::test_the_region_portal_write_is_refused_since_344_made_the_portal_read_only().
 * This file originally pinned a root-fix for the three inline grid switches
 * on the REGION shipping-agency screen - charge_agency, appear_charger_agency
 * and is_frozen (AppearChargerAgencyPortalTrait:377, :383 and :389) - which
 * used to 404 for every region manager (see the history below). #344 made
 * the whole region shipping-agency screen view-only
 * (AppearChargerAgencyController::shippingAgencyPortalIsReadOnly() now
 * returns true), so update() now aborts 403 from
 * denyShippingAgencyPortalWriteWhenReadOnly() - called before
 * authorizeShippingAgency() or any switch/owner logic runs. There is no
 * longer a region write path left for any of these three switches, or for
 * the owner-reassignment/country-re-derivation behaviour below, to exercise.
 *
 * Every test in this file now pins that blanket refusal instead: 403, and
 * the row on the way out is byte-identical to the row on the way in. The
 * real switch-permission gate and the real owner-reassignment/
 * country-re-derivation behaviour are still exercised through a live write
 * from the COUNTRY portal, which #344 left untouched
 * (ShippingAgencyHookRootFixTest::test_the_country_portal_can_still_grant_and_revoke_charge_agency
 * and ::test_the_country_portal_can_still_flip_appear_charger_agency) - no
 * protection dropped out of the suite, it moved to where it is still live.
 *
 * Original history, preserved because it explains why these three switches
 * and this one owner-derivation path are grouped in one file: a
 * laravel-admin inline switch posts ONE column plus `_edit_inline` and the
 * PUT override; it never posts app_owner_id, which the edit form does. The
 * shared saving() hook reads `$appOwnerId = $form->input('app_owner_id')`
 * (trait:539) and hands it to the portal's
 * assignShippingAgencyCountryOnSave(), and only the region implementation
 * dereferenced that id (User::whereIn('country_id', areaCountries())
 * ->find($appOwnerId) -> find(null) -> no row -> abort(404) INSIDE
 * callSaving(), before the form wrote anything) - Country ignores
 * $appOwnerId entirely on edit, and the platform portal has no tenancy key
 * to derive, so neither had the bug. That root-fix predates #344; #344 did
 * not reopen it, it simply closed the region write path the fix restored.
 */
class RegionChargerSwitchesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private ?Admin $regionManager = null;
    private ?int $regionId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the real MySQL schema: agencies, regions, charge_agencies, admin RBAC.');
        }

        foreach ([
            'agencies', 'users', 'charge_agencies', 'countries',
            'regions', 'region_countries',
            'admin_users', 'admin_roles', 'admin_role_users',
            'admin_permissions', 'admin_role_permissions',
        ] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Cache::flush();
    }

    // ---------------------------------------------------------------
    // Fixtures.
    // ---------------------------------------------------------------

    private function country(string $tag): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'KARIM-RGSW-' . $tag,
            'e_name'     => 'KARIM-RGSW-' . $tag,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function user(string $tag, int $countryId, array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name'                  => 'karim-rgsw-' . $tag,
            'uid'                  => (string) random_int(1000000, 9999999),
            'appear_charger_agency' => 0,
            'country_id'            => $countryId,
            'created_at'            => now(),
            'updated_at'            => now(),
        ], $extra));

        return User::find($id);
    }

    /** type 2 = shipping agency. */
    private function shippingAgency(int $ownerId, int $countryId, array $extra = []): int
    {
        return (int) DB::table('agencies')->insertGetId(array_merge([
            'name'         => 'karim-rgsw-' . uniqid(),
            'type'         => 2,
            'status'       => 1,
            'is_frozen'    => 0,
            'app_owner_id' => $ownerId,
            'country_id'   => $countryId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));
    }

    /**
     * Permissions through a ROLE. can() reads roles UNION admin_user_permissions
     * (pinned in AppSettingsRoutesGateTest); the role path is the one position
     * accounts actually use.
     */
    private function loginRegionManager(array $slugs, array $countryIds): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'karim-rgsw-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'KARIM-RGSW-MGR',
            'type'       => 'region',
            'country_id' => $countryIds[0],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('karim-rgsw-role-' . uniqid(), [
            'name' => 'KARIM-RGSW-ROLE',
            'type' => 'admin',
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (!$permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name'       => 'karim-rgsw-' . $slug,
                    'slug'       => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        $this->regionId = (int) DB::table('regions')->insertGetId([
            'name'       => 'karim-rgsw-region-' . uniqid(),
            'manager_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($countryIds as $countryId) {
            DB::table('region_countries')->insert([
                'country_id' => $countryId,
                'region_id'  => $this->regionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // cachedPermissions() and the region scope both memoise, and every row
        // above was written with raw SQL, which triggers no flush.
        Cache::flush();

        $admin = Admin::find($adminId);
        \Encore\Admin\Facades\Admin::guard()->login($admin);
        Auth::login($admin);

        return $this->regionManager = $admin;
    }

    /**
     * Bind a request the way the framework does.
     *
     * XMLHttpRequest on purpose, and not only because it is what the grid
     * sends: a refused request reaches Encore\Admin\Auth\Permission::error(),
     * whose non-ajax branch ends in Pjax::respond(), which calls exit() and
     * takes the PHPUnit process down with it.
     */
    private function bindRequest(string $uri, array $body): void
    {
        $request = Request::create($uri, 'PUT', $body, [], [], [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    /**
     * Exactly what laravel-admin's inline grid switch posts: one column, plus
     * _edit_inline and the PUT override
     * (vendor/encore/laravel-admin/resources/views/grid/inline-edit/switch.blade.php).
     * No app_owner_id - that is the whole point of this file.
     */
    private function regionSwitch(int $agencyId, string $column, int $value): void
    {
        $this->bindRequest('/region/charge-agencies/' . $agencyId, [
            $column        => $value,
            '_edit_inline' => true,
            '_token'       => 'x',
        ]);

        app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class)->update($agencyId);
    }

    private function hasGrant(int $agencyId): bool
    {
        return ChargeAgency::where('agency_id', $agencyId)->exists();
    }

    private function storedCountry(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('country_id');
    }

    /**
     * #344 refuses every region write before any switch/owner logic runs
     * (denyShippingAgencyPortalWriteWhenReadOnly(), called first inside
     * update()) - so every switch attempt in this file must land here: a 403,
     * never the write it used to ask for.
     */
    private function assertRegionSwitchRefused(int $agencyId, string $column, int $value): void
    {
        try {
            $this->regionSwitch($agencyId, $column, $value);
            $this->fail("a region write must be refused outright since #344 - it must not even reach the {$column} switch");
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // ---------------------------------------------------------------
    // #344: the region shipping-agency screen is view-only, so all three
    // switches are refused outright - none of them may reach the grant.
    // ---------------------------------------------------------------

    public function test_the_region_grid_switch_cannot_grant_or_revoke_charge_agency(): void
    {
        $countryId = $this->country('A');
        $owner     = $this->user('charge-owner', $countryId);
        $agencyId  = $this->shippingAgency($owner->id, $countryId);

        $this->loginRegionManager(['edit-shipping-agency', 'switches-switch-shipping-agency'], [$countryId]);

        $this->assertRegionSwitchRefused($agencyId, 'charge_agency', 1);
        $this->assertFalse($this->hasGrant($agencyId), 'a refused write must not have granted charge rights');

        $this->assertRegionSwitchRefused($agencyId, 'charge_agency', 0);
        $this->assertFalse($this->hasGrant($agencyId), 'still refused, and still nothing granted');
    }

    public function test_the_region_grid_switch_cannot_flip_appear_charger_agency(): void
    {
        $countryId = $this->country('B');
        $owner     = $this->user('appear-owner', $countryId);
        $agencyId  = $this->shippingAgency($owner->id, $countryId);

        $this->loginRegionManager(['edit-shipping-agency', 'switches-switch-shipping-agency'], [$countryId]);

        $this->assertRegionSwitchRefused($agencyId, 'appear_charger_agency', 1);
        $this->assertEquals(
            0,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'a refused write must not have listed the owner as a charger'
        );
    }

    /**
     * The third switch, and the one that proves the refusal is not
     * charger-specific: is_frozen is an ordinary column with no switch
     * permission of its own and no charger logic behind it, and #344 refuses
     * it the same way as the other two.
     */
    public function test_the_region_grid_switch_cannot_freeze_or_unfreeze(): void
    {
        $countryId = $this->country('C');
        $owner     = $this->user('freeze-owner', $countryId);
        $agencyId  = $this->shippingAgency($owner->id, $countryId);

        $this->loginRegionManager(['edit-shipping-agency', 'switches-switch-shipping-agency'], [$countryId]);

        $this->assertRegionSwitchRefused($agencyId, 'is_frozen', 1);
        $this->assertEquals(0, DB::table('agencies')->where('id', $agencyId)->value('is_frozen'),
            'a refused write must not have frozen the agency');
    }

    // ---------------------------------------------------------------
    // #344: the owner-reassignment/country-re-derivation path is refused
    // the same way, before it ever runs. The live behaviour these three
    // used to pin (switch leaves country alone, a real owner change moves
    // it, an outside-region owner is refused) is still exercised through a
    // real write on the COUNTRY portal
    // (ShippingAgencyHookRootFixTest::test_the_country_portal_can_still_grant_and_revoke_charge_agency
    // and ::test_the_country_portal_can_still_flip_appear_charger_agency) -
    // Country's own assignShippingAgencyCountryOnSave() ignores
    // app_owner_id entirely and pins the stored country, so the
    // outside-region-owner scope check below is unique to Region's
    // implementation and has no country equivalent to point at; pinned
    // here as a refused-write regression guard instead.
    // ---------------------------------------------------------------

    /**
     * A switch carries no owner and never reaches the derivation now - #344's
     * blanket refusal fires first. Kept as a named case (not folded into the
     * generic switch-refusal tests above) because it is also the reverse-risk
     * half from before #344: even if the read-only gate were ever narrowed
     * back to just the switches, a switch still must not re-home the agency.
     */
    public function test_a_switch_leaves_the_stored_country_untouched(): void
    {
        $homeCountry  = $this->country('D-HOME');
        $otherCountry = $this->country('D-OTHER');

        $owner    = $this->user('stale-owner', $otherCountry);
        $agencyId = $this->shippingAgency($owner->id, $homeCountry);

        $this->loginRegionManager(
            ['edit-shipping-agency', 'switches-switch-shipping-agency'],
            [$homeCountry, $otherCountry]
        );

        $this->assertRegionSwitchRefused($agencyId, 'charge_agency', 1);

        $this->assertSame(
            $homeCountry,
            $this->storedCountry($agencyId),
            'a refused switch must not re-home the agency, not even onto its own owner country'
        );
    }

    /**
     * SUPERSEDED by #344: an edit that hands the agency to a new owner used to
     * move country_id with it (0bb0882c) - the region write path that did
     * that no longer exists, so this now only pins that the attempt is
     * refused outright and the agency stays exactly where it was, owner and
     * country both. The real re-derivation behaviour is still exercised
     * through a real write on the country portal
     * (ShippingAgencyHookRootFixTest, referenced above).
     */
    public function test_an_edit_with_a_new_owner_is_refused_and_does_not_move_the_country(): void
    {
        $countryA = $this->country('E-A');
        $countryB = $this->country('E-B');

        $oldOwner = $this->user('old-owner', $countryA);
        $newOwner = $this->user('new-owner', $countryB);
        $agencyId = $this->shippingAgency($oldOwner->id, $countryA);

        $this->loginRegionManager(['edit-shipping-agency'], [$countryA, $countryB]);

        $this->bindRequest('/region/charge-agencies/' . $agencyId, [
            'app_owner_id' => $newOwner->id,
            'name'         => 'karim-rgsw-reassigned',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => 'x',
        ]);

        try {
            app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class)->update($agencyId);
            $this->fail('a region write must be refused outright since #344 - it must not reach the re-derivation');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(
            $countryA,
            $this->storedCountry($agencyId),
            'a refused write must not move the agency to the new owner\'s country'
        );
        $this->assertSame(
            (int) $oldOwner->id,
            (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'),
            'and the owner must not have changed either'
        );
    }

    /**
     * SUPERSEDED by #344, same shape as the previous test: this used to pin
     * the tenancy check inside the derivation (an owner outside the region
     * gets 404'd from inside callSaving()). #344's blanket refusal now fires
     * first and outright (403) before that scoped lookup is ever reached, so
     * an owner outside the region is still refused - just earlier, and for a
     * blanket reason rather than a scoped one. Kept as a named case, not
     * merged into the generic switch tests: the whole point of this file is
     * that this specific attack (submit an owner from outside the region on
     * an edit) is what the pre-#344 fix targeted, and it must stay refused
     * under #344 too, not just incidentally happen to be.
     */
    public function test_an_edit_with_an_owner_outside_the_region_is_still_refused(): void
    {
        $insideCountry  = $this->country('F-IN');
        $outsideCountry = $this->country('F-OUT');

        $owner        = $this->user('inside-owner', $insideCountry);
        $foreignOwner = $this->user('outside-owner', $outsideCountry);
        $agencyId     = $this->shippingAgency($owner->id, $insideCountry);

        $this->loginRegionManager(['edit-shipping-agency'], [$insideCountry]);

        $this->bindRequest('/region/charge-agencies/' . $agencyId, [
            'app_owner_id' => $foreignOwner->id,
            'name'         => 'karim-rgsw-hijacked',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => 'x',
        ]);

        try {
            app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class)->update($agencyId);
            $this->fail('an owner outside the region must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(
            $insideCountry,
            $this->storedCountry($agencyId),
            'and nothing may be written on the way out'
        );
        $this->assertSame(
            (int) $owner->id,
            (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'),
            'the owner must not have changed either'
        );
    }

    /**
     * Stale docblock note (kept passing, meaning unchanged, mechanism
     * updated): this used to pin that a manager denied the switch permission
     * still could not flip a switch by hand once the pre-#344 404 bug was
     * fixed. Since #344, denyShippingAgencyPortalWriteWhenReadOnly() fires
     * before the switches-switch-shipping-agency check ever runs
     * (AppearChargerAgencyPortalTrait:226 vs :437), so this manager is now
     * refused by the blanket #344 gate first - the same 403, reached one
     * check earlier. The permission gate itself has no region write path
     * left to guard, but a manager without it must obviously stay refused
     * too, so the case is kept rather than deleted.
     */
    public function test_a_region_manager_without_the_switch_permission_is_still_refused(): void
    {
        $countryId = $this->country('G');
        $owner     = $this->user('denied-owner', $countryId);
        $agencyId  = $this->shippingAgency($owner->id, $countryId);

        $this->loginRegionManager(['edit-shipping-agency'], [$countryId]);

        try {
            $this->regionSwitch($agencyId, 'charge_agency', 1);
            $this->fail('a manager without switches-switch-shipping-agency must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertFalse($this->hasGrant($agencyId), 'and nothing may be written on the way out');
    }
}
