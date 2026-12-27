<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Security review 2026-09-29 (#233): the 4f674848 unification of the admin
 * "hosts" screen (admin/ag/users) onto the Region/Country AgencyUserPortalTrait
 * broke the screen it unified while every existing test stayed green, because
 * nothing exercised it end to end.
 *
 * Three findings, three guards:
 *
 *  1. CRITICAL - portalAgencyProfileUrl() called route('agency.profile'),
 *     which does not exist (only admin./country./region./bd.-prefixed ones
 *     do). laravel-admin's own exception handling turns the resulting
 *     RouteNotFoundException into a 200 response carrying an in-page
 *     "Route [agency.profile] not defined" error box and no rows - a screen
 *     that looks like it loaded and shows nothing.
 *  2. HIGH - moving grid() onto the shared trait replaced this platform-wide
 *     roster's six row actions (ChargeSwitch/InviteSwitch/CanPlaySwitch/
 *     KickOfAgency/KickOfFamily/ChangeAgency) with the country/region
 *     default (no custom actions, edit and delete both closed, export off).
 *     Restored via a new per-controller hook, configureHostRowActions().
 *  3. authorizeUser() (added by the same unification, closing a real gap -
 *     see AdamHostsProbeTest) had no regression guard: a `return;` mutation
 *     at its top survived every existing test.
 */
class AgencyHostsRosterTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin grids need the MySQL schema.');
        }

        // The whole /ag route group sits behind WebAgencyFeatureEnable, which
        // abort(403)s unless this cache key is 1.
        Cache::put('host_agency', 1);
    }

    private function signInAsAdministrator(): Admin
    {
        DB::table('admin_users')->where('id', 1)->delete();

        DB::table('admin_users')->insert([
            'id'         => 1,
            'email'   => 'qa-hosts-roster-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA Hosts Roster',
            'type'       => 'employee',
            'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = Admin::findOrFail(1);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function countryId(string $label): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => $label . '-' . uniqid(), 'e_name' => $label . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A host row, optionally belonging to an agency/family, in the given country. */
    private function host(int $countryId, int $agencyId = 0, int $familyId = 0): User
    {
        $user = User::factory()->create([
            'uid'       => (string) random_int(10000000, 99999999),
            'type_user'  => 1,
            'country_id' => $countryId,
        ]);

        DB::table('users')->where('id', $user->id)->update([
            'is_host'   => 1,
            'agency_id' => $agencyId,
            'family_id' => $familyId,
            'can_play'  => 0,
        ]);

        return User::findOrFail($user->id);
    }

    // ------------------------------------------------------------------
    // 1. CRITICAL: the roster must render, not the "not defined" error box.
    // ------------------------------------------------------------------

    public function test_roster_renders_with_a_host_in_a_type_1_agency(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->countryId('adam-roster');
        $owner     = $this->host($countryId);

        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'adam-roster-agency', 'type' => 1, 'coins' => 0,
            'is_frozen' => 0, 'status' => 1, 'app_owner_id' => $owner->id,
            'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $host = $this->host($countryId, $agencyId);

        $response = $this->get('/admin/ag/users?agency_id=' . $agencyId);

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringNotContainsString('not defined', $html,
            'a broken route() call turned the roster into an error box instead of rows');
        $this->assertStringContainsString((string) $host->id, $html,
            'the seeded host never rendered - the roster has no rows');
        $this->assertStringContainsString('/admin/agencies/profile/' . $agencyId, $html,
            'the agency card link did not resolve to the admin agency profile route');
    }

    // ------------------------------------------------------------------
    // 2. HIGH: the admin's own row actions, restored - and not leaked
    //    onto the country/region screens that never had them.
    // ------------------------------------------------------------------

    public function test_admin_sees_its_six_row_actions(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->countryId('adam-actions');
        $owner     = $this->host($countryId);
        $agencyId  = DB::table('agencies')->insertGetId([
            'name' => 'adam-actions-agency', 'type' => 1, 'coins' => 0,
            'is_frozen' => 0, 'status' => 1, 'app_owner_id' => $owner->id,
            'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->host($countryId, $agencyId, familyId: 1);

        $html = $this->get('/admin/ag/users?agency_id=' . $agencyId)->getContent();
        $actionsCell = $this->actionsCellText($html);

        foreach ([
            'Can Play'          => 'CanPlaySwitchAction',
            'Show Invite Code'  => 'InviteSwitchAction',
            'Kick from agency'  => 'KickOfAgencyAction',
            'Kick from family'  => 'KickOfFamilyAction',
            'Change agency'     => 'ChangeAgencyAction',
        ] as $label => $action) {
            $this->assertStringContainsString($label, $actionsCell,
                "$action is missing from the admin hosts roster's action menu (looked for: $label)");
        }
    }

    /**
     * The actions dropdown's own text, not the whole page - the page also
     * embeds shared modal templates and a client-side translations dictionary
     * that repeat some of these same labels regardless of what this row's
     * actions closure actually added (measured: a bare "Change agency" search
     * against the full country-screen page matched a batch-action modal
     * title present on every grid, independent of row actions).
     */
    private function actionsCellText(string $html): string
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $cells = $xpath->query("//td[contains(concat(' ', normalize-space(@class), ' '), ' column-__actions__ ')]");
        $this->assertGreaterThan(0, $cells->length, 'the grid rendered no actions cell at all');

        $text = '';
        foreach ($cells as $cell) {
            $text .= $cell->textContent . "\n";
        }

        return $text;
    }

    /**
     * Omar's review of #233: the fake permission slug this test used to grant
     * ('*-' . uniqid(), not the literal '*' Admin::user()->can('*') actually
     * checks for) never made the country admin "super", so the real RBAC
     * guard rejected the request with a genuine 403. laravel-admin's Pjax
     * handling calls exit() on a non-ajax rejection, which silently killed
     * the whole PHPUnit process (no "Tests: X" summary, exit code 0) instead
     * of failing one test - confirmed reproducible 3x in isolation before
     * this fix. The real permission a country admin needs for this screen is
     * 'browse-host' (PermissionTypeSeeder: 'host' key, COUNTRY type,
     * ['browse', 'edit', 'show']) - granting that, instead of a fake
     * wildcard-shaped slug, is what makes the request actually succeed with
     * a real 200 so the test can inspect the actions cell, which is the only
     * way to prove the admin-only actions are absent rather than just
     * assuming a 403 page has none.
     */
    public function test_country_and_region_do_not_gain_the_admin_actions(): void
    {
        $countryId = $this->countryId('adam-no-leak');

        $countryAdminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-country-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA Country', 'type' => 'country', 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('country');
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $countryAdminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permId = DB::table('admin_permissions')->where('slug', 'browse-host')->value('id');
        if (!$permId) {
            $permId = DB::table('admin_permissions')->insertGetId([
                'name' => 'Browse host', 'slug' => 'browse-host',
                'http_method' => '', 'http_path' => '',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('admin_role_permissions')->insertOrIgnore([
            'role_id' => $roleId, 'permission_id' => $permId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $owner = $this->host($countryId);
        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'adam-no-leak-agency', 'type' => 1, 'coins' => 0,
            'is_frozen' => 0, 'status' => 1, 'app_owner_id' => $owner->id,
            'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->host($countryId, $agencyId, familyId: 1);

        $this->actingAs(Admin::findOrFail($countryAdminId), 'admin');

        // X-Requested-With as a second line of defence (same pattern as
        // RegionTwinGuardsTest:927): if the permission grant above is ever
        // wrong or a different guard rejects this request, laravel-admin's
        // Pjax handling responds ajax-style instead of calling exit() on a
        // non-ajax rejection - a clean PHPUnit failure, not a killed process.
        $response = $this->get('/country/ag/users?agency_id=' . $agencyId, ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk();
        $html = $response->getContent();
        $actionsCell = $this->actionsCellText($html);

        foreach (['Transfer Earnings', 'Can Play', 'Kick from agency', 'Kick from family', 'Change agency'] as $label) {
            $this->assertStringNotContainsString($label, $actionsCell,
                "the country hosts screen's action menu gained the admin-only action \"$label\" - it must stay country/region-scoped");
        }
    }

    // ------------------------------------------------------------------
    // 3. authorizeUser() regression guard.
    // ------------------------------------------------------------------

    public function test_a_scoped_admin_gets_404_opening_a_host_outside_the_filtered_country(): void
    {
        $this->signInAsAdministrator();

        $inCountry  = $this->countryId('adam-auth-in');
        $outCountry = $this->countryId('adam-auth-out');

        $host = $this->host($outCountry);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/ag/users/' . $host->id . '/edit');

        $response->assertStatus(404);
    }

    public function test_a_scoped_admin_can_still_open_a_host_inside_the_filtered_country(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->countryId('adam-auth-control');
        $host      = $this->host($inCountry);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/ag/users/' . $host->id . '/edit');

        $response->assertOk();
    }
}
