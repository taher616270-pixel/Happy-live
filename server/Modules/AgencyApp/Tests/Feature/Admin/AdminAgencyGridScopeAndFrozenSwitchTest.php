<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #348 batch 2, step 1 (grid()): grid() built its own preview-scope query
 * inline (`$countryID = Common::filteredAreaIds(); ...->when($countryID,
 * ...)`) instead of calling the constrainAgenciesToPortal() hook edit()/
 * profile() now use - two copies of the exact same predicate. Refactored to
 * call the hook; this is a pure de-duplication (same Common::filteredAreaIds()
 * underneath), not a behaviour change, so this test is a lock-in guard: it
 * must read the same before and after the refactor.
 *
 * Also locks in the is_frozen freeze switch - the one grid column with no
 * equivalent in AgencyPortalTrait's grid() (Country/Region never had this
 * capability), so nothing else in the suite renders this screen's grid HTML
 * and would notice if it silently disappeared during any future pass.
 */
class AdminAgencyGridScopeAndFrozenSwitchTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin agency screen needs the MySQL schema.');
        }

        Cache::put('host_agency', 1);
    }

    private function signInAsAdministrator(): int
    {
        DB::table('admin_users')->where('id', 1)->delete();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-348b-admin-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA 348b Admin',
            'type'       => 'employee',
            'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-348b-' . uniqid(), 'e_name' => 'QA-348b-EN-' . uniqid(), 'status' => '1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertAgency(int $countryId, string $name): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => $name, 'app_owner_id' => null, 'type' => 1,
            'country_id' => $countryId, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Scoped to the grid TABLE's own rows, not the whole page: the page also
     * embeds a "Change users agency" modal (ChangeUsersAgencyAction) whose
     * `new_agency_id` <select> lists every agency unscoped - a real, separate
     * finding, reported on #348 rather than fixed here (it is not part of
     * grid()'s own row-scope this step is about, and needs its own look at
     * whether Country/Region share it).
     */
    private function gridRowNames(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $rows = $xpath->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' grid-table ')]");
        $this->assertGreaterThan(0, $rows->length, 'the page rendered no grid table at all');

        return [$rows->item(0)->textContent];
    }

    public function test_grid_still_scopes_by_the_preview_filter_after_the_hook_refactor(): void
    {
        $this->signInAsAdministrator();

        $inCountry = $this->insertCountry();
        $outCountry = $this->insertCountry();
        $ownName = 'QA-348b-OWN-' . uniqid();
        $foreignName = 'QA-348b-FOREIGN-' . uniqid();
        $this->insertAgency($inCountry, $ownName);
        $this->insertAgency($outCountry, $foreignName);

        session(['filter_country_id' => $inCountry]);

        $response = $this->get('/admin/agencies');
        $response->assertOk();

        [$tableText] = $this->gridRowNames($response->getContent());

        $this->assertStringContainsString($ownName, $tableText);
        $this->assertStringNotContainsString($foreignName, $tableText);
    }

    public function test_grid_has_no_restriction_without_a_preview_filter(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->insertCountry();
        $name = 'QA-348b-ALL-' . uniqid();
        $this->insertAgency($countryId, $name);

        $response = $this->get('/admin/agencies');

        $response->assertOk();
        $response->assertSee($name);
    }

    public function test_the_frozen_switch_column_still_renders(): void
    {
        $this->signInAsAdministrator();

        $countryId = $this->insertCountry();
        $this->insertAgency($countryId, 'QA-348b-FROZEN-' . uniqid());

        $response = $this->get('/admin/agencies');

        $response->assertOk();
        // the frozen cell itself, so a failure names what the column drew instead of printing the whole page
        $found = preg_match('#<td[^>]*column-is_frozen[^>]*>(.*?)</td>#s', (string) $response->getContent(), $cell);
        $this->assertSame(1, $found, 'the grid has no frozen column');
        // the kit's switch: a checkbox that saves itself (data-ajax-toggle) for is_frozen (the engine's grid-switch-* class is gone with the kit)
        $this->assertMatchesRegularExpression('#<input[^>]*data-ajax-toggle[^>]*data-field="is_frozen"#', $cell[1], 'the frozen column drew: ' . trim(strip_tags($cell[1], '<input><span>')));
    }
}
