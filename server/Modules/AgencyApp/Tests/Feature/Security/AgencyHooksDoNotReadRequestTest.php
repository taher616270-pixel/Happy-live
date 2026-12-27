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
 * The agency half of the pattern 7145e6f closed on User.
 *
 * Agency::boot() registered a saving hook that read three values out of the
 * CURRENT HTTP REQUEST: phone_code, charge_agency and appear_charger_agency.
 * A saving hook fires for every caller of save(), so the values were accepted
 * by every endpoint that saves an agency - and three of those are ordinary
 * auth:sanctum API routes, not admin screens:
 *
 *   POST /api/agencies/update-info  SalaryTransaction Api\AgencyController:335
 *                                   - resolves the agency straight from the
 *                                   agency_id in the body and NEVER CHECKS
 *                                   OWNERSHIP, so the target is anyone's
 *   POST /api/agencies/{id}         Api\V2\AgencyController@update ->
 *                                   AgencyService::update:415 - own agency
 *   POST /api/host-agency-edit      Dashboard\AgencyAppController ->
 *                                   AgencyService::editAgency:1315
 *
 * charge_agencies is the flag that makes an agency a paid charging agency (the
 * same flag 7145e6f names); users.appear_charger_agency is what lists an
 * agency's owner as a charger to every user in the app
 * (AgentSalaryTransactionController:252, Common.php:2855) - and that branch
 * wrote it ON A DIFFERENT USER, the target agency's app_owner_id, from inside
 * the hook.
 *
 * The fix is deletion, and the reason is measured rather than assumed: unlike
 * the shipping grid, no Agency screen ever sent these keys.
 *
 *  - charge_agency / appear_charger_agency are grid switches that exist only
 *    on the SHIPPING grids (AppearChargerAgencyController:301 and :307,
 *    AppearChargerAgencyPortalTrait:344 and :350), whose grid model is
 *    ShippingAgency. Neither key appears on any of the six
 *    new Form(new Agency()) screens, nor on any Agency grid.
 *  - phone_code is a genuine host-agency form value, but the form already
 *    DECLARES it - $row->hidden('phone_code') at AgencyController:752,
 *    AgencyPortalTrait:747 and Bd/AgencyController:731, the input the
 *    intl-tel widget writes the dial code into - so laravel-admin saves it
 *    through its own field pipeline and the hook only duplicated the write.
 *
 * Both halves are asserted below: the API can no longer move anything, and the
 * panel still saves what it always saved.
 *
 * ShippingAgency::boot():323,333 still carries the same two reads and is NOT
 * changed here, because there the reads DO have a legitimate caller. See
 * test_shipping_agency_still_takes_its_switches_from_the_request().
 */
class AgencyHooksDoNotReadRequestTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the real MySQL schema: agencies, charge_agencies, admin RBAC.');
        }

        foreach (['agencies', 'users', 'charge_agencies', 'admin_users', 'admin_roles', 'admin_role_users'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Cache::flush();
    }

    // ---------------------------------------------------------------
    // Fixtures.
    // ---------------------------------------------------------------

    private function user(string $tag, array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name'                  => 'adam-agh-' . $tag,
            'uid'                  => (string) random_int(1000000, 9999999),
            'appear_charger_agency' => 0,
            'created_at'            => now(),
            'updated_at'            => now(),
        ], $extra));

        return User::find($id);
    }

    /** type 1 = host agency (Agency), type 2 = shipping agency (ShippingAgency). */
    private function agency(int $type, ?int $ownerId = null, array $extra = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name'         => 'adam-agh-' . $type . '-' . uniqid(),
            'type'         => $type,
            'status'       => 1,
            'is_frozen'    => 0,
            'app_owner_id' => $ownerId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));
    }

    /**
     * A real Sanctum device-session token, not Sanctum::actingAs(): the API
     * group runs checkLatestToken, which rejects a token whose primary key is
     * null - which is exactly what a transient acting-as token has.
     */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('adam-agh')->plainTextToken];
    }

    /** Bind a request the way the framework does, for the hook-level cases. */
    private function bindRequest(Request $request): void
    {
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
    }

    // ---------------------------------------------------------------
    // THE EXPLOIT: an ordinary signed-in user, over real HTTP.
    // ---------------------------------------------------------------

    /**
     * The worst of the three entry points. update_info() takes agency_id from
     * the body, looks the agency up, and saves it - with no check that the
     * caller owns it, is in it, or is an admin. The save was the whole
     * exploit: a signed-in stranger turned any host agency into a paid
     * charging agency with one extra body field.
     */
    public function test_a_stranger_cannot_grant_a_host_agency_charge_rights_through_update_info(): void
    {
        $victimOwner = $this->user('victim-owner');
        $agencyId    = $this->agency(1, $victimOwner->id);
        $attacker    = $this->user('attacker');

        $this->assertSame(0, ChargeAgency::where('agency_id', $agencyId)->count(), 'precondition');

        $this->withHeaders($this->bearer($attacker))
            ->postJson('/api/agencies/update-info', [
                'agency_id'     => $agencyId,
                'charge_agency' => 1,
            ])
            // 200 until the root was closed: update-info took agency_id from the
            // body and saved with no ownership check at all. A stranger is now
            // refused before anything is written, so the hook never even runs.
            ->assertStatus(403);

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a stranger must not be able to make an agency a paid charging agency'
        );
    }

    /**
     * The revoke half. charge_agency=0 deleted the row, so the same stranger
     * could strip a paying agency of the rights it pays for - a denial of
     * service against that agency's entire charging business.
     */
    public function test_a_stranger_cannot_revoke_a_host_agency_charge_rights_through_update_info(): void
    {
        $agencyId = $this->agency(1, $this->user('victim-owner-2')->id);
        ChargeAgency::create(['agency_id' => $agencyId]);

        $attacker = $this->user('attacker-2');

        $this->withHeaders($this->bearer($attacker))
            ->postJson('/api/agencies/update-info', ['agency_id' => $agencyId, 'charge_agency' => 0])
            // 200 until the root was closed: update-info took agency_id from the
            // body and saved with no ownership check at all. A stranger is now
            // refused before anything is written, so the hook never even runs.
            ->assertStatus(403);

        $this->assertSame(
            1,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a stranger must not be able to revoke charge rights'
        );
    }

    /**
     * THE TENANCY CROSSING. The appear_charger_agency branch did not write the
     * agency at all - it wrote users.appear_charger_agency on the agency's
     * app_owner_id. So the body of a request authenticated as user A changed a
     * column on user B, and that column decides whether B is offered to every
     * user in the app as a charger.
     */
    public function test_a_stranger_cannot_flip_another_users_appear_charger_agency(): void
    {
        $victimOwner = $this->user('victim-owner-3', ['appear_charger_agency' => 1]);
        $agencyId    = $this->agency(1, $victimOwner->id);
        $attacker    = $this->user('attacker-3');

        // Form encoding, deliberately: the branch compared with === against the
        // integer 1, so a form-encoded "1" fell through to the ELSE and
        // switched the flag OFF. Either encoding moved somebody else's row.
        $this->withHeaders($this->bearer($attacker))
            ->post('/api/agencies/update-info', [
                'agency_id'             => $agencyId,
                'appear_charger_agency' => '1',
            ])
            // 200 until the root was closed: update-info took agency_id from the
            // body and saved with no ownership check at all. A stranger is now
            // refused before anything is written, so the hook never even runs.
            ->assertStatus(403);

        $this->assertEquals(
            1,
            DB::table('users')->where('id', $victimOwner->id)->value('appear_charger_agency'),
            "another user's charger visibility must not be writable from an agency save"
        );
    }

    /**
     * phone_code is half of the agency's contact number. Overwriting it
     * silently breaks the number the panel and the exports render, and the
     * same stranger could do it to any agency.
     */
    public function test_a_stranger_cannot_overwrite_a_host_agency_phone_code(): void
    {
        $agencyId = $this->agency(1, $this->user('victim-owner-4')->id, ['phone_code' => '+20']);
        $attacker = $this->user('attacker-4');

        $this->withHeaders($this->bearer($attacker))
            ->postJson('/api/agencies/update-info', ['agency_id' => $agencyId, 'phone_code' => '+999'])
            // 200 until the root was closed: update-info took agency_id from the
            // body and saved with no ownership check at all. A stranger is now
            // refused before anything is written, so the hook never even runs.
            ->assertStatus(403);

        $this->assertSame(
            '+20',
            DB::table('agencies')->where('id', $agencyId)->value('phone_code'),
            'phone_code belongs to the admin form, not to an API body'
        );
    }

    /**
     * The second entry point, and the one that needs no victim: an agency
     * owner editing their OWN agency granted themselves the paid flag. That is
     * a billing bypass rather than a tenancy break, and it is why "admin-only
     * surface" was not a safe reading of this hook.
     */
    public function test_an_agency_owner_cannot_grant_their_own_agency_charge_rights(): void
    {
        $owner    = $this->user('self-owner');
        $agencyId = $this->agency(1, $owner->id);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        // The endpoint is behind a cached feature flag and Cache::flush() runs
        // in setUp, so without this the route answers 500 and proves nothing.
        Cache::forever('host_agency', 1);

        $this->withHeaders($this->bearer($owner->fresh()))
            ->postJson('/api/agencies/' . $agencyId, ['name' => 'adam-agh-renamed', 'charge_agency' => 1])
            ->assertStatus(200);

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'an owner must not be able to buy the charging feature by editing their own agency'
        );
    }

    /** The third entry point: the host-agency dashboard edit. */
    public function test_host_agency_edit_cannot_grant_charge_rights(): void
    {
        $owner    = $this->user('self-owner-2');
        $agencyId = $this->agency(1, $owner->id);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        $this->withHeaders($this->bearer($owner->fresh()))
            ->postJson('/api/host-agency-edit', [
                'name'          => 'adam-agh-renamed-2',
                'phone'         => '1000000',
                'charge_agency' => 1,
            ])
            ->assertStatus(200);

        $this->assertSame(0, ChargeAgency::where('agency_id', $agencyId)->count());
    }

    // ---------------------------------------------------------------
    // THE PANEL, which none of the above may have broken.
    // ---------------------------------------------------------------

    /**
     * The agency form refuses to save without a BD to attach the agency to
     * (AgencyController:846 - one default BD for the whole app, owner
     * 2026-09-07), so the panel cases need one to exist.
     */
    private function defaultBdId(): int
    {
        return DB::table('admin_users')->insertGetId([
            'email'   => 'adam-agh-bd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'ADAM-AGH-BD',
            'type'       => 'bd',
            'default'    => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function loginSuperAdmin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'adam-agh-admin-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'ADAM-AGH-ADMIN',
            'type'       => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator'),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = Admin::find($adminId);

        \Encore\Admin\Facades\Admin::guard()->login($admin);
        Auth::login($admin);

        return $admin;
    }

    /**
     * The one thing the deleted hook did that the panel actually wanted.
     *
     * The dial code reaches the form as phone_code, and the form declares
     * $row->hidden('phone_code') (AgencyController:752), so laravel-admin
     * writes it through its own field pipeline. This drives the real resource
     * update to show that - with the model hook gone - the value still lands.
     */
    public function test_the_host_agency_panel_form_still_saves_the_phone_code(): void
    {
        $agencyId = $this->agency(1, $this->user('panel-owner')->id, [
            'phone'      => '1000000',
            'phone_code' => '+20',
            'bd_id'      => $this->defaultBdId(),
        ]);

        $this->loginSuperAdmin();

        $this->bindRequest(Request::create('/admin/agencies/' . $agencyId, 'PUT', [
            'name'       => 'adam-agh-panel',
            'phone'      => '1234567',
            'phone_code' => '+966',
            'status'     => 1,
            'type'       => 1,
            'is_frozen'  => 0,
            '_token'     => 'x',
        ]));

        app(\Modules\AgencyApp\Http\Controllers\Admin\AgencyController::class)->update($agencyId);

        $row = DB::table('agencies')->where('id', $agencyId)->first();

        $this->assertSame('+966', $row->phone_code, 'the declared hidden field is the writer, not the hook');
        $this->assertSame('1234567', $row->phone);
        $this->assertSame('adam-agh-panel', $row->name);
    }

    /**
     * Freezing is the other agency-wide switch on the same screens, and the
     * reverse risk of this task: breaking it would be worse than the hole. It
     * never went through the deleted hook - is_frozen is a real column and a
     * declared form field (AgencyController:681) - and this measures that.
     */
    public function test_the_panel_can_still_freeze_and_unfreeze_a_host_agency(): void
    {
        $agencyId = $this->agency(1, $this->user('panel-owner-2')->id, ['bd_id' => $this->defaultBdId()]);

        $this->loginSuperAdmin();

        $body = [
            'name'   => 'adam-agh-freeze',
            'phone'  => '1234567',
            'status' => 1,
            'type'   => 1,
            '_token' => 'x',
        ];

        $this->bindRequest(Request::create('/admin/agencies/' . $agencyId, 'PUT', $body + ['is_frozen' => 1]));
        app(\Modules\AgencyApp\Http\Controllers\Admin\AgencyController::class)->update($agencyId);
        $this->assertEquals(1, DB::table('agencies')->where('id', $agencyId)->value('is_frozen'), 'freeze');

        $this->bindRequest(Request::create('/admin/agencies/' . $agencyId, 'PUT', $body + ['is_frozen' => 0]));
        app(\Modules\AgencyApp\Http\Controllers\Admin\AgencyController::class)->update($agencyId);
        $this->assertEquals(0, DB::table('agencies')->where('id', $agencyId)->value('is_frozen'), 'unfreeze');
    }

    // ---------------------------------------------------------------
    // The open finding, pinned.
    // ---------------------------------------------------------------

    /**
     * The shipping-agency hook is gone (moved onto the two controllers that
     * own the switch screens, matching Agency). The open finding this file
     * used to carry is closed, and the panel paths that must keep working are
     * driven against the real controllers in ShippingAgencyHookRootFixTest.
     *
     * What stays here is the rule itself: a bare save() must apply nothing.
     */
    public function test_shipping_agency_no_longer_takes_its_switches_from_the_request(): void
    {
        $owner    = $this->user('shipping-owner');
        $agencyId = $this->agency(2, $owner->id);

        $this->bindRequest(Request::create('/admin/shipping-agency/' . $agencyId, 'POST', [
            'charge_agency'         => 1,
            'appear_charger_agency' => 1,
            '_edit_inline'          => true,
        ]));

        ShippingAgency::withoutGlobalScopes()->find($agencyId)->save();

        $this->assertSame(
            0,
            ChargeAgency::where('agency_id', $agencyId)->count(),
            'a bare save must not grant charge rights from the request body'
        );

        $this->assertNotEquals(
            1,
            DB::table('users')->where('id', $owner->id)->value('appear_charger_agency'),
            'a saving hook must not write another user row from the request'
        );
    }
}
