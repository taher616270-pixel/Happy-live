<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\AdminScreenFatalRegressionTest;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;

/**
 * /admin/agency-user-job/{agency_id}: 500 for any agency that had operators,
 * fine for any agency that had none.
 *
 * The grid asked for a row action that was never written:
 *
 *     $actions->add(new \App\Admin\Actions\CustomEditAction());
 *
 * App\Admin\Actions\CustomEditAction has never existed in this repository's
 * history, and the comment above it — "// Add your custom action" — is the
 * laravel-admin documentation's own placeholder line. It was unfinished
 * scaffolding, in a controller that also carried a commented-out create() with
 * a dd() inside it and a detail() whose every column was commented out.
 *
 * The callback runs once per row inside Grid::build(). Grid::render() wraps
 * that in catch (\Exception), and a missing class raises an Error, which is not
 * an Exception — so unlike the professional-bd forms this one escaped as an
 * uncaught 500 rather than a silent panel. It still hid, because it needs data:
 * with an empty grid the callback never runs, so every seeded/demo database and
 * every test that opened the page on an empty table saw a healthy 200.
 *
 * That is why the fixture here inserts a row. A test that opens this screen on
 * an empty table asserts nothing.
 *
 * Removed rather than repaired, because "Edit" on this screen was broken in
 * three independent places and not one of them worked:
 *
 *   1. the action class never existed;
 *   2. edit($id, Content $content) received {agency_id} as $id — Laravel
 *      splices method dependencies positionally, not by name
 *      (Illuminate\Routing\ResolvesRouteDependencies::resolveMethodDependencies)
 *      — so it findOrFail()d the agency's id in the jobs table, giving a 404,
 *      or the wrong row whenever a job id happened to equal an agency id;
 *   3. no PUT/PATCH route was ever registered, so the form had nowhere to
 *      submit even if it had opened.
 *
 * There was no broken feature to fix here, only scaffolding to finish removing.
 */
class AgencyUserJobGridRendersWithRowsTest extends AgencyRegressionTestCase
{
    use DetectsAdminExceptionPanel;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_user_jobs', 'admin_users', 'admin_roles', 'admin_role_users'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /**
     * The regression itself. This is the state the screen was 500 in.
     */
    public function test_grid_renders_for_an_agency_that_has_operators(): void
    {
        $this->loginAsPlatformAdmin();

        [$agencyId, $userName] = $this->agencyWithOneOperator();

        $response = $this->get('/admin/agency-user-job/' . $agencyId);

        $this->assertSame(
            200,
            $response->getStatusCode(),
            '/admin/agency-user-job/' . $agencyId . ' returned ' . $response->getStatusCode()
            . ' for an agency holding one agency_user_jobs row.'
        );

        $this->assertNoAdminExceptionPanel($response, '/admin/agency-user-job/{agency_id}');

        $this->assertStringContainsString(
            $userName,
            $response->getContent(),
            'The grid must actually list the operator row. Without a row on the page the '
            . 'row-action callback never runs and this test proves nothing.'
        );
    }

    /**
     * The state that always passed, kept so a future change cannot fix the
     * populated grid by breaking the empty one.
     */
    public function test_grid_renders_for_an_agency_that_has_none(): void
    {
        $this->loginAsPlatformAdmin();

        $agencyId = $this->insertAgency();

        $response = $this->get('/admin/agency-user-job/' . $agencyId);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNoAdminExceptionPanel($response, '/admin/agency-user-job/{agency_id} (empty)');
    }

    /**
     * The edit leg stays gone. Re-adding a route here without also fixing the
     * positional-binding bug and adding an update route would put back a link
     * that opens the wrong row and cannot be saved.
     */
    public function test_the_resource_exposes_no_edit_update_or_destroy_route(): void
    {
        $offenders = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_contains($route->uri(), 'agency-user-job')) {
                continue;
            }

            $isWrite = (bool) array_intersect(['PUT', 'PATCH', 'DELETE'], $route->methods());

            if ($isWrite || str_ends_with($route->uri(), '/edit')) {
                $offenders[] = implode('|', $route->methods()) . ' ' . $route->uri();
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "agency-user-job has an edit/update/destroy route again:\n  "
            . implode("\n  ", $offenders) . "\n"
            . 'AgencyUserJobController::edit() bound {agency_id} to $id and there is no '
            . 'update() to submit to; re-adding a route means fixing both first.'
        );
    }

    /** The row action that never existed must not come back. */
    public function test_the_grid_asks_for_no_row_action_class_that_does_not_exist(): void
    {
        $source = file_get_contents(base_path('Modules/AgencyApp/Http/Controllers/Admin/AgencyUserJobController.php'));

        $this->assertStringNotContainsString(
            'CustomEditAction',
            $source,
            'AgencyUserJobController references CustomEditAction again; no such class has ever '
            . 'existed in this repository.'
        );
    }

    // ---- fixtures ----------------------------------------------------------

    /** @return array{0:int,1:string} agency id, and the operator name on the page */
    private function agencyWithOneOperator(): array
    {
        $agencyId = $this->insertAgency();

        $name = 'QAAUJ' . uniqid();
        $user = $this->makeUser(['name' => $name]);

        DB::table('agency_user_jobs')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $user->id,
            'type'       => 'requestManger',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$agencyId, $name];
    }

    /**
     * Same shape as AdminScreenFatalRegressionTest::loginAsPlatformAdmin().
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-auj-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-AUJ',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => '*-' . $suffix,
            'http_method' => '',
            'http_path'   => '*',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }
}
