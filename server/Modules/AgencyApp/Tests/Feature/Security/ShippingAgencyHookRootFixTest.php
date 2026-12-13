<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAgency;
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
 * The shipping half of the pattern AgencyHooksDoNotReadRequestTest closed on
 * Agency and 7145e6f closed on User.
 *
 * ShippingAgency::boot() registered a `saving` hook that read charge_agency and
 * appear_charger_agency out of the CURRENT HTTP REQUEST instead of out of the
 * model. A `saving` hook fires for every caller of save(), so every code path
 * that saved a shipping agency during a request accepted both keys as extra
 * body fields - and request()->has() answers from all(), so the query string
 * worked as well as the body and the JSON bag.
 *
 * Four call sites reached it live. Two are legitimate (the platform grid and
 * the region/country portal grids); the other two were each patched by
 * stripping the keys off their own request:
 *
 *   FormRequestController:573  sealAgencyHookFields() - the approval screen,
 *                              which an admin_users row of type `bd` reaches
 *                              through resolveScopedRequest() with NO
 *                              Permission::check() at all.
 *   Api\AgencyController:130   forgetAdminOnlyFields() - POST
 *                              /api/agencies/update-info.
 *
 * Sealing call sites is not a fix, it is a list: the fourth site,
 * ChargeAction2:91 ($agency->save() inside the wallet top-up action, gated on
 * `add-switch-coin-recharge`), was never on that list, so a recharge admin
 * bought the paid charging feature by adding one field to the action POST. Any
 * new code path that saves a ShippingAgency inside a request re-opened the hole
 * the same silent way.
 *
 * So the hook is DELETED and the two reads move onto the two screens that own
 * the decision (ShippingAgency::applyChargerSwitches(),
 * AppearChargerAgencyController:509 and AppearChargerAgencyPortalTrait:557).
 *
 * The reverse risk is the real risk here, and it is what most of this file
 * measures: unlike Agency, the shipping grids DO send these keys, so a
 * deletion without the explicit call would have silently stopped the panel from
 * granting or revoking charge rights on five clients. Every legitimate call
 * site gets a grant-and-revoke case below.
 */
class ShippingAgencyHookRootFixTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the real MySQL schema: agencies, charge_agencies, admin RBAC.');
        }

        foreach ([
            'agencies', 'users', 'charge_agencies', 'countries',
            'admin_users', 'admin_roles', 'admin_role_users',
            'admin_permissions', 'admin_user_permissions',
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

    private function countryId(): int
    {
        $existing = DB::table('countries')->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('countries')->insertGetId([
            'name'       => 'KARIM-SHIP-CTRY',
            'e_name'     => 'KARIM-SHIP-CTRY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function user(string $tag, array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name'                  => 'karim-ship-' . $tag,
            'uid'                  => (string) random_int(1000000, 9999999),
            'appear_charger_agency' => 0,
            'country_id'            => $this->countryId(),
            'created_at'            => now(),
            'updated_at'            => now(),
        ], $extra));

        return User::find($id);
    }

    /** type 2 = shipping agency (ShippingAgency); type 1 would be a host agency. */
    private function shippingAgency(?int $ownerId = null, array $extra = []): int
    {
        return (int) DB::table('agencies')->insertGetId(array_merge([
            'name'         => 'karim-ship-' . uniqid(),
            'type'         => 2,
            'status'       => 1,
            'is_frozen'    => 0,
            'app_owner_id' => $ownerId,
            'country_id'   => $this->countryId(),
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));
    }

    private function admin(string $tag, array $extra = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'karim-ship-' . $tag . '-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'KARIM-SHIP-' . strtoupper($tag),
            'type'       => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));

        return Admin::find($id);
    }

    private function login(Admin $admin): Admin
    {
        \Encore\Admin\Facades\Admin::guard()->login($admin);
        Auth::login($admin);

        return $admin;
    }

    private function loginSuperAdmin(): Admin
    {
        $admin = $this->admin('super');

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator'),
            'user_id'    => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->login($admin->fresh());
    }

    /**
     * Attach permissions through a ROLE. can() reads roles UNION
     * admin_user_permissions (pinned in AppSettingsRoutesGateTest); the role
     * path is the one position accounts actually use.
     *
     * The slugs are created if the test DB is missing them: this schema ships
     * only part of the permission surface.
     */
    private function grantPermissions(Admin $admin, array $slugs): void
    {
        $roleId = $this->adminRoleId('karim-ship-role-' . uniqid(), [
            'name' => 'KARIM-SHIP-ROLE',
            'type' => 'admin',
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (!$permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name'       => 'karim-ship-' . $slug,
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

        // cachedPermissions() memoises per admin id for 10 minutes; the rows
        // above were written with raw SQL, which triggers no flush.
        Cache::flush();
    }

    /**
     * Bind a request the way the framework does.
     *
     * The route resolver matters: Form::isCreating() reads the route NAME, and
     * the portal forms branch on it.
     */
    private function bindRequest(Request $request): void
    {
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    /**
     * Exactly what laravel-admin's inline grid switch posts: one field, plus
     * _edit_inline and the PUT override
     * (vendor/encore/laravel-admin/resources/views/grid/inline-edit/switch.blade.php).
     *
     * Not the edit form - the edit form never renders these two. This payload
     * is the whole legitimate mechanism, and the reason the hook could not
     * simply be deleted: neither key is a DECLARED form field (neither is even
     * a column on `agencies`), so Form::prepareUpdate() drops both before the
     * model is touched and $this->model->save() is a no-op write.
     */
    private function inlineSwitch(string $column, int $value): array
    {
        return [
            $column        => $value,
            '_edit_inline' => true,
            '_token'       => 'x',
        ];
    }

    private function hasGrant(int $agencyId): bool
    {
        return ChargeAgency::where('agency_id', $agencyId)->exists();
    }

    // ---------------------------------------------------------------
    // The root: a save is just a save again.
    // ---------------------------------------------------------------

    /**
     * The whole point. Saving a shipping agency while charge_agency=1 sits in
     * the ambient request must do nothing at all - no seal, no allow-list, no
     * screen involved.
     *
     * This is the case that makes every unlisted call site safe by
     * construction, including the one the call-site sweep missed
     * (ChargeAction2:91).
     */
    public function test_a_bare_save_no_longer_grants_charge_rights_from_the_request(): void
    {
        $owner    = $this->user('bare-owner');
        $agencyId = $this->shippingAgency($owner->id);

        $this->bindRequest(Request::create('/admin/charge-agencies/' . $agencyId, 'PUT', [
            'charge_agency'         => 1,
            'appear_charger_agency' => 1,
            '_edit_inline'          => true,
        ]));

        ShippingAgency::withoutGlobalScopes()->find($agencyId)->save();

        $this->assertFalse(
            $this->hasGrant($agencyId),
            'a model save must not read the paid charging flag out of the HTTP request'
        );

        $this->assertEquals(
            0,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'a model save must not write another user row out of the HTTP request'
        );
    }

    /** The revoke direction of the same thing: a save must not strip a paying agency either. */
    public function test_a_bare_save_no_longer_revokes_charge_rights_from_the_request(): void
    {
        $agencyId = $this->shippingAgency($this->user('bare-owner-2')->id);
        ChargeAgency::create(['agency_id' => $agencyId]);

        $this->bindRequest(Request::create('/admin/charge-agencies/' . $agencyId, 'PUT', [
            'charge_agency' => 0,
            '_edit_inline'  => true,
        ]));

        ShippingAgency::withoutGlobalScopes()->find($agencyId)->save();

        $this->assertTrue($this->hasGrant($agencyId), 'a save must not revoke what it did not grant');
    }

    /**
     * The call site the earlier sweep missed, driven end to end.
     *
     * ChargeAction2 tops up the agency wallet and calls $agency->save()
     * (ChargeAction2:91) inside a request whose body the caller controls. Its
     * own gate is `add-switch-coin-recharge` - a DIFFERENT permission from the
     * shipping grid's - so before the hook was deleted, a recharge admin
     * granted the paid charging feature for free by appending one field to the
     * action POST. Nothing was sealed here; the root fix is what closes it.
     */
    public function test_the_wallet_top_up_action_cannot_grant_charge_rights(): void
    {
        $owner    = $this->user('topup-owner');
        $agencyId = $this->shippingAgency($owner->id, ['coins' => 0]);

        $admin = $this->admin('recharge');
        $this->grantPermissions($admin, ['add-switch-coin-recharge']);
        $this->login($admin->fresh());

        $request = Request::create('/admin/_handle_action_', 'POST', [
            'agency_id'             => $agencyId,
            'charge_type'           => 'increment',
            'amount'                => 1,
            'charge_agency'         => 1,
            'appear_charger_agency' => 1,
        ]);
        $this->bindRequest($request);

        (new \Modules\PaymentGateways\Admin\Actions\ChargeAction2())->handle($request);

        $this->assertFalse(
            $this->hasGrant($agencyId),
            'topping up a wallet must not be able to buy the paid charging feature'
        );

        $this->assertEquals(
            0,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'topping up a wallet must not list the owner as a charger'
        );
    }

    // ---------------------------------------------------------------
    // Legitimate call site 1/3: the platform grid.
    // ---------------------------------------------------------------

    private function platformSwitch(int $agencyId, string $column, int $value): void
    {
        $this->bindRequest(Request::create(
            '/admin/charge-agencies/' . $agencyId,
            'PUT',
            $this->inlineSwitch($column, $value)
        ));

        app(\Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController::class)->update($agencyId);
    }

    public function test_the_platform_grid_can_still_grant_and_revoke_charge_agency(): void
    {
        $agencyId = $this->shippingAgency($this->user('platform-owner')->id);
        $this->loginSuperAdmin();

        $this->platformSwitch($agencyId, 'charge_agency', 1);
        $this->assertTrue($this->hasGrant($agencyId), 'the panel must still be able to GRANT charge rights');

        $this->platformSwitch($agencyId, 'charge_agency', 0);
        $this->assertFalse($this->hasGrant($agencyId), 'the panel must still be able to REVOKE charge rights');
    }

    public function test_the_platform_grid_can_still_flip_appear_charger_agency(): void
    {
        $owner    = $this->user('platform-owner-2');
        $agencyId = $this->shippingAgency($owner->id);
        $this->loginSuperAdmin();

        $this->platformSwitch($agencyId, 'appear_charger_agency', 1);
        $this->assertEquals(1, DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'), 'list');

        $this->platformSwitch($agencyId, 'appear_charger_agency', 0);
        $this->assertEquals(0, DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'), 'unlist');
    }

    /**
     * The other half of the reverse risk, and the reason applyChargerSwitches()
     * treats a missing key as "untouched" rather than as 0.
     *
     * An ordinary edit (rename, phone, url) posts neither switch. If absence
     * read as off, every rename would silently cancel the agency's paid
     * charging rights and unlist its owner - a far bigger outage than the hole
     * this task closes.
     */
    public function test_an_ordinary_edit_that_sends_no_switch_leaves_both_alone(): void
    {
        $owner    = $this->user('platform-owner-3', ['appear_charger_agency' => 1]);
        $agencyId = $this->shippingAgency($owner->id);
        ChargeAgency::create(['agency_id' => $agencyId]);

        $this->loginSuperAdmin();

        $this->bindRequest(Request::create('/admin/charge-agencies/' . $agencyId, 'PUT', [
            'app_owner_id' => $owner->id,
            'name'         => 'karim-ship-renamed',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => 'x',
        ]));

        app(\Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController::class)->update($agencyId);

        $this->assertSame(
            'karim-ship-renamed',
            DB::table('agencies')->where('id', $agencyId)->value('name'),
            'the edit itself must still work'
        );
        $this->assertTrue($this->hasGrant($agencyId), 'a rename must not revoke charge rights');
        $this->assertEquals(
            1,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'a rename must not unlist the owner'
        );
    }

    // ---------------------------------------------------------------
    // Legitimate call sites 2/3 and 3/3: the country and region portals.
    // ---------------------------------------------------------------

    /**
     * A country portal manager: scoped by admin_users.country_id, which is the
     * same key constrainShippingAgenciesToPortal() and authorizeShippingAgency()
     * use.
     */
    private function loginCountryManager(array $slugs): Admin
    {
        $admin = $this->admin('country-mgr', [
            'type'       => 'country',
            'country_id' => $this->countryId(),
        ]);

        $this->grantPermissions($admin, $slugs);

        return $this->login($admin->fresh());
    }

    public function test_the_country_portal_can_no_longer_grant_the_charge_agency_mark(): void
    {
        // owner 2026-11-05: the mark is the admin's alone, a country account holding every permission is still refused
        $agencyId = $this->shippingAgency($this->user('country-owner')->id);

        $this->loginCountryManager(['edit-shipping-agency', 'switches-switch-shipping-agency']);

        $controller = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class);

        $this->bindRequest(Request::create(
            '/country/charge-agencies/' . $agencyId,
            'PUT',
            $this->inlineSwitch('charge_agency', 1)
        ));
        try {
            $controller->update($agencyId);
            $this->fail('the country portal granted the mark');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertFalse($this->hasGrant($agencyId), 'nothing was granted');
    }

    /** owner 2026-11-05, Hesham's regions spec 1112 section 2: a charge agency is the admin's alone, the country portal flips no switch of it either */
    public function test_the_country_portal_can_no_longer_flip_appear_charger_agency(): void
    {
        $owner    = $this->user('country-owner-2');
        $agencyId = $this->shippingAgency($owner->id);
        $before   = DB::table('users')->where('id', $owner->id)->value('appear_charger_agency');

        $this->loginCountryManager(['edit-shipping-agency', 'switches-switch-shipping-agency']);

        $controller = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class);

        $this->bindRequest(Request::create(
            '/country/charge-agencies/' . $agencyId,
            'PUT',
            $this->inlineSwitch('appear_charger_agency', 1)
        ));
        try {
            $controller->update($agencyId);
            $this->fail('the country portal flipped appear_charger_agency');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertEquals($before, DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'), 'nothing was flipped');
    }

    /**
     * The write-side twin of the grid's `switches-switch-` gate, which until
     * now only decided whether to RENDER the switches. The default portal
     * grant is browse/create/edit (PermissionTypeSeeder:1456 lists
     * `switches-switch` as an `additional`, outside the COUNTRY/REGION sets),
     * so the manager below is the ordinary case, not an exotic one - and a
     * hand-made PUT was all it took.
     */
    public function test_a_portal_manager_without_the_switch_permission_cannot_grant_charge_rights(): void
    {
        $agencyId = $this->shippingAgency($this->user('country-owner-3')->id);

        $this->loginCountryManager(['edit-shipping-agency']);

        $this->bindRequest(Request::create(
            '/country/charge-agencies/' . $agencyId,
            'PUT',
            $this->inlineSwitch('charge_agency', 1)
        ));

        try {
            app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class)->update($agencyId);
            $this->fail('a manager without switches-switch-shipping-agency must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertFalse($this->hasGrant($agencyId), 'and nothing may be written on the way out');
    }

    /**
     * SUPERSEDED by owner decision #344 (2026-09-29): Region's
     * AppearChargerAgencyController::shippingAgencyPortalIsReadOnly() is now
     * true, so update() aborts 403 (AppearChargerAgencyPortalTrait::
     * denyShippingAgencyPortalWriteWhenReadOnly(), called before
     * authorizeShippingAgency() or the form ever saves) - there is no longer
     * a region write path left to grant or revoke a charge-agency switch
     * through. The country test above this one still exercises the real
     * switch-permission gate through a live write; this one now pins the
     * blanket refusal itself, on both the grant and the revoke shape of the
     * payload.
     */
    public function test_the_region_portal_write_is_refused_since_344_made_the_portal_read_only(): void
    {
        $owner    = $this->user('region-owner');
        $agencyId = $this->shippingAgency($owner->id);

        $admin = $this->admin('region-mgr', [
            'type'       => 'region',
            'country_id' => $this->countryId(),
        ]);
        $this->grantPermissions($admin, ['edit-shipping-agency', 'switches-switch-shipping-agency']);
        $this->login($admin->fresh());

        $regionId = DB::table('regions')->insertGetId([
            'name'       => 'karim-ship-region-' . uniqid(),
            'manager_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'country_id' => $this->countryId(),
            'region_id'  => $regionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::flush();

        $controller = app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class);

        $body = [
            'app_owner_id' => $owner->id,
            'name'         => 'karim-ship-region-agency',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => 'x',
        ];

        $this->bindRequest(Request::create('/region/charge-agencies/' . $agencyId, 'PUT', $body + ['charge_agency' => 1]));
        try {
            $controller->update($agencyId);
            $this->fail('a region write must be refused outright since #344 - it must not even reach the grant');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertFalse($this->hasGrant($agencyId), 'a refused write must not have granted anything');

        $this->bindRequest(Request::create('/region/charge-agencies/' . $agencyId, 'PUT', $body + ['charge_agency' => 0]));
        try {
            $controller->update($agencyId);
            $this->fail('same refusal on the revoke shape of the payload');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
