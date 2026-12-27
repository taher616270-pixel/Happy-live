<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\AgencyApp\Entities\AdditionalInfo;

/**
 * Who may decide an agency application, measured 2026-09-07.
 *
 * AcceptAgencyAction and RefuseAgencyAction are reached through laravel-admin's
 * _handle_action_ endpoint from two grids, each with its own scope:
 *
 *   Modules/AgencyApp/.../RequestAgencyController:98   whereIn('country_id', Common::filteredAreaIds())
 *   Modules/AdminPositions/Country/.../RequestAgencyController:120    where('bd_id', Auth::user()->id)
 *
 * Those two are the whole reachable surface: _handle_action_ is routed on
 * /admin (laravel-admin's own route) and on /country (Modules/Country
 * Routes/web.php:252) and nowhere else, so region and BD managers cannot press
 * these buttons at all.
 *
 * Neither scope survived the click. handle() re-reads the row with
 * Agency::find($request->id) -- and $request->id is a field of the POST body the
 * client sends, separate from the _key laravel-admin resolves for authorize().
 * So the id decided is not the id authorised, and nothing checked either one:
 * any signed-in reviewer could accept or refuse any agency on the platform.
 *
 * Refusing is the damaging half. It is not a rejection of a pending form:
 * $agency->delete() soft-deletes the row and fires AgencyObserver::deleted(),
 * which drops the join requests, detaches the owner and kicks every member. A
 * reviewer in one country could delete a live agency in another.
 *
 * The other half of the rule matters just as much and is asserted here too: a
 * reviewer must still be able to decide the applications their own grid shows
 * them. A check that locks out the people the screen is for is worse than the
 * hole it closes.
 *
 * Owner 11-12: an application is approved or refused by the platform admin from the panel only - never by a BD, nor by a country account.
 * The country portal's request grid (it drew the applications whose bd_id was the signed-in account) is gone, and so are its two
 * decisions on /country/_handle_action_: a country or sub country manager decides none, its own country's included. The applications that
 * waited for a country account are on the admin's grid.
 */
class AgencyDecisionActionsStayInTheDecidersScopeTest extends AgencyRegressionTestCase
{
    private const ACCEPT = \Modules\AgencyApp\Actions\AcceptAgencyAction::class;

    private const REFUSE = \Modules\AgencyApp\Actions\RefuseAgencyAction::class;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['additional_infos', 'admin_users', 'countries'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());
        Mail::fake();
    }

    // ---------------------------------------------------------------- fixtures

    private function countryId(string $label): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'QA-' . $label . '-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A pending application in a given country, assigned to a given BD.
     *
     * Written directly rather than through the app: this file is about who may
     * decide it, and the decision reads country_id, bd_id and status.
     */
    private function pendingRequest(int $countryId, ?int $bdId = null): Agency
    {
        $ownerId = $this->makeUser(['country_id' => $countryId])->id;

        $id = $this->insertAgency([
            'app_owner_id' => $ownerId,
            'country_id'   => $countryId,
            'bd_id'        => $bdId,
            'status'       => 0,
            'type'         => 1,
        ]);

        AdditionalInfo::create([
            'agency_id' => $id,
            'status'    => 0,
            'gmail'     => null,
            'country'   => (string) $countryId,
        ]);

        return Agency::findOrFail($id);
    }

    private function reviewer(string $type, ?int $countryId = null, string $role = 'administrator'): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_reviewer_' . uniqid(),
            'password'   => bcrypt('qa-reviewer'),
            'name'       => 'QA Reviewer',
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId($role, ['name' => ucfirst($role), 'type' => 'admin']),
            'user_id'    => $id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Every test in this file asserts tenancy scope, not permission: the
        // names all read "...still decides..." or "...cannot ... in another
        // country". Since b6e40079 the decision actions also check the slug, so
        // without this grant the file would go green for the wrong reason -- a
        // reviewer blocked by permission looks identical to one blocked by scope.
        $this->grantDecisionSlug($role);

        return Admin::find($id);
    }

    /**
     * Grant the accept/refuse decision slugs to a role, creating the permission
     * rows if the seeded surface is absent. The suite database carries only the
     * migration-planted slugs, so a strict lookup would fail here for a reason
     * that has nothing to do with what this file tests.
     */
    private function grantDecisionSlug(string $role): void
    {
        $roleId = $this->adminRoleId($role, ['name' => ucfirst($role), 'type' => 'admin']);

        foreach (['accept-agency-request-agencies', 'refuse-agency-request-agencies'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name'       => $slug,
                    'slug'       => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    /**
     * Press the row button the way the grid does. _key and id are sent
     * separately on purpose: that is the shape of the request, and the two being
     * different fields is the reason authorize() alone cannot close this.
     */
    private function press(Admin $admin, string $action, Agency $agency, string $panel = 'admin', ?int $key = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/' . $panel . '/_handle_action_', [
                '_action' => str_replace(chr(92), '_', $action),
                '_model'  => str_replace(chr(92), '_', Agency::class),
                '_key'    => $key ?? $agency->id,
                'id'      => $agency->id,
            ]);
    }

    private function wasRefused(Agency $agency): bool
    {
        return DB::table('agencies')->where('id', $agency->id)->value('deleted_at') !== null;
    }

    private function wasAccepted(Agency $agency): bool
    {
        return (int) DB::table('agencies')->where('id', $agency->id)->value('status') === 1;
    }

    // ------------------------------------------------------------- out of scope

    public function test_a_country_manager_cannot_refuse_an_agency_in_another_country(): void
    {
        $mine = $this->countryId('mine');
        $theirs = $this->countryId('theirs');

        $reviewer = $this->reviewer('country', $mine, 'country');
        $agency = $this->pendingRequest($theirs, bdId: 999999);

        $this->press($reviewer, self::REFUSE, $agency, 'country');

        $this->assertFalse(
            $this->wasRefused($agency),
            'A reviewer for one country deleted a pending agency belonging to another. Refusing is '
            . 'a soft-delete plus AgencyObserver::deleted(), which kicks every member.'
        );
    }

    public function test_a_country_manager_cannot_accept_an_agency_in_another_country(): void
    {
        $mine = $this->countryId('mine');
        $theirs = $this->countryId('theirs');

        $reviewer = $this->reviewer('country', $mine, 'country');
        $agency = $this->pendingRequest($theirs, bdId: 999999);

        $this->press($reviewer, self::ACCEPT, $agency, 'country');

        $this->assertFalse(
            $this->wasAccepted($agency),
            'A reviewer for one country approved an agency belonging to another.'
        );
    }

    /**
     * The specific hole authorize() alone cannot close: _key and id are separate
     * fields, so a reviewer can have laravel-admin resolve a row they are
     * allowed to touch while handle() acts on one they are not.
     */
    public function test_the_row_the_grid_authorises_is_the_row_that_is_decided(): void
    {
        $mine = $this->countryId('mine');
        $theirs = $this->countryId('theirs');

        $reviewer = $this->reviewer('country', $mine, 'country');
        $decoy = $this->pendingRequest($mine, bdId: $reviewer->id);
        $target = $this->pendingRequest($theirs, bdId: 999999);

        $this->press($reviewer, self::REFUSE, $target, 'country', key: $decoy->id);

        $this->assertFalse(
            $this->wasRefused($target),
            'authorize() was handed the in-scope _key while handle() acted on the out-of-scope id.'
        );
    }

    // --------------------------------------------- a country account decides none (owner 11-12)

    /** RED on the parent: the country manager accepted an application of its own country */
    public function test_a_country_manager_decides_no_application_of_their_own_country(): void
    {
        $mine = $this->countryId('mine');

        $reviewer = $this->reviewer('country', $mine, 'country');
        $agency = $this->pendingRequest($mine, bdId: 999999);

        $this->press($reviewer, self::ACCEPT, $agency, 'country');
        $this->press($reviewer, self::REFUSE, $agency, 'country');

        $this->assertFalse($this->wasAccepted($agency), 'a country account approved an agency application');
        $this->assertFalse($this->wasRefused($agency), 'a country account refused an agency application');
    }

    /** RED on the parent: an application whose bd_id was the country account was its to decide, in any country */
    public function test_a_country_manager_decides_no_application_it_is_named_the_bd_of(): void
    {
        $mine = $this->countryId('mine');
        $elsewhere = $this->countryId('elsewhere');

        $reviewer = $this->reviewer('country', $mine, 'country');
        $agency = $this->pendingRequest($elsewhere, bdId: $reviewer->id);
        $own = $this->pendingRequest($mine, bdId: $reviewer->id);

        $this->press($reviewer, self::REFUSE, $agency, 'country');
        $this->press($reviewer, self::REFUSE, $own, 'country');

        $this->assertFalse($this->wasRefused($agency), 'the bd_id of an application made a country account its decider');
        $this->assertFalse($this->wasRefused($own), 'the bd_id of an application made a country account its decider');
    }

    /** RED on the parent: a sub country manager accepted an application of its country */
    public function test_a_sub_country_manager_decides_no_application(): void
    {
        $mine = $this->countryId('mine');

        $reviewer = $this->reviewer('sub_country', $mine, 'country');
        $agency = $this->pendingRequest($mine, bdId: 999999);

        $this->press($reviewer, self::ACCEPT, $agency, 'country');

        $this->assertFalse($this->wasAccepted($agency), 'a sub country account approved an agency application');
    }

    /** the application that waited for a country account (its bd_id) is on the platform admin's grid, and the admin decides it */
    public function test_the_admin_sees_and_decides_an_application_that_waited_for_a_country_account(): void
    {
        $mine = $this->countryId('mine');
        $countryAccount = $this->reviewer('country', $mine, 'country');
        $agency = $this->pendingRequest($mine, bdId: $countryAccount->id);
        DB::table('agencies')->where('id', $agency->id)->update(['name' => 'QA-WAITED-' . $agency->id]);

        $admin = $this->reviewer('employee', null, 'administrator');
        // the request screen opens only with the host agency setting on (RequestAgencyController::index)
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);
        $this->app['auth']->forgetGuards();
        $html = (string) $this->actingAs($admin, 'admin')->get('/admin/request-agencies')->assertOk()->getContent();
        $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, 'the grid drew an exception');
        $this->assertStringContainsString('QA-WAITED-' . $agency->id, $html, 'the application is not on the admin\'s grid');

        $this->press($admin, self::ACCEPT, $agency);
        $this->assertTrue($this->wasAccepted($agency), 'the admin could not decide it');
    }

    // ----------------------------------------------------------------- in scope

    /**
     * The reviewer the /admin grid is actually built for, and the one a
     * type-based check would have taken the screen away from: an ordinary staff
     * account, not an administrator and without '*', holding
     * accept-agency-request-agencies. Their grid applies
     * ->when(Common::filteredAreaIds(), ...) and filterCountryIds() answers []
     * for them -- so every pending request is theirs to decide, and it has to
     * stay that way.
     */
    public function test_an_ordinary_admin_panel_reviewer_still_decides_pending_requests(): void
    {
        $anywhere = $this->countryId('anywhere');

        $reviewer = $this->reviewer('employee', null, 'qa-staff');

        $this->assertFalse(
            $reviewer->isAdministrator() || $reviewer->can('*'),
            'fixture precondition: this reviewer must NOT be unrestricted, or the test proves nothing'
        );

        $agency = $this->pendingRequest($anywhere, bdId: 999999);

        $this->press($reviewer, self::ACCEPT, $agency);

        $this->assertTrue(
            $this->wasAccepted($agency),
            'A scope check that reads the actor\'s type instead of their grid\'s predicate locks '
            . 'ordinary /admin staff out of the review screen. That is worse than the hole it closes.'
        );
    }

    /**
     * The slug is the gate in handle() (AgencyActionsRequirePermissionTest pinned it on the country portal's reviewers until their screen
     * went): a staff account of the platform panel that does not hold accept-agency-request-agencies / refuse-agency-request-agencies
     * decides nothing, whatever its grid shows it.
     */
    public function test_an_admin_panel_reviewer_without_the_decision_slugs_decides_nothing(): void
    {
        $anywhere = $this->countryId('anywhere');
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa_noslug_' . uniqid(), 'password' => bcrypt('qa-reviewer'), 'name' => 'QA No Slug', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('qa-noslug-' . uniqid(), ['type' => 'admin']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $reviewer = Admin::find($id);
        $this->assertFalse($reviewer->can('accept-agency-request-agencies') || $reviewer->can('refuse-agency-request-agencies') || $reviewer->can('*'), 'fixture precondition: no decision slug');

        $accepted = $this->pendingRequest($anywhere, bdId: 999999);
        $refused = $this->pendingRequest($anywhere, bdId: 999999);
        $this->press($reviewer, self::ACCEPT, $accepted);
        $this->press($reviewer, self::REFUSE, $refused);

        $this->assertFalse($this->wasAccepted($accepted), 'a reviewer without the slug approved an application');
        $this->assertFalse($this->wasRefused($refused), 'a reviewer without the slug refused an application');
    }

    public function test_a_platform_administrator_is_unrestricted(): void
    {
        $anywhere = $this->countryId('anywhere');

        $reviewer = $this->reviewer('employee', null, 'administrator');
        $agency = $this->pendingRequest($anywhere, bdId: 999999);

        $this->press($reviewer, self::ACCEPT, $agency);

        $this->assertTrue(
            $this->wasAccepted($agency),
            'The shared main-admin panel must be unaffected.'
        );
    }
}
