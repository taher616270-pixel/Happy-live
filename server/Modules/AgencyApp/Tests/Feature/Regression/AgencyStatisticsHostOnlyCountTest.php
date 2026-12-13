<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\AdminScreenFatalRegressionTest;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Illuminate\Support\Facades\DB;

/**
 * The "Number of agencies" tile on /admin/agency-statistic.
 *
 * It sat next to numbers that are host-agency-only (active agencies with a
 * salary row, agency salaries, host users) and linked to the `admin/agencies`
 * grid, which lists host agencies only — but it was built from
 * DB::table('agencies')->count(), which has neither HostAgencyScope
 * (agencies.type = 1) nor the SoftDeletes filter. On the demo that read 6
 * where the grid it links to shows 5: five host agencies plus the one
 * shipping agency.
 *
 * Guarded here through the real HTTP screen, by delta rather than by an
 * absolute number, so the assertion holds whatever the schema already
 * contains: adding one host agency must move the tile by exactly one, and a
 * shipping agency or a deleted host agency must not move it at all.
 */
class AgencyStatisticsHostOnlyCountTest extends AgencyRegressionTestCase
{
    public function test_tile_counts_host_agencies_only(): void
    {
        $this->loginAsPlatformAdmin();

        $before = $this->renderedAgencyCount();

        $this->insertAgency(['type' => 1]);
        $this->insertAgency(['type' => 2]);
        $this->insertAgency(['type' => 1, 'deleted_at' => now()]);

        $this->assertSame(
            $before + 1,
            $this->renderedAgencyCount(),
            'the tile must move by the one live host agency only — not by the shipping agency, not by the deleted host agency'
        );
    }

    /**
     * The screen has one controller again. Its API twin
     * (Api\V1\AgencyStatisticController) built the identical payload behind no
     * route at all, and selected the `salary` column that
     * 2025_08_17_081025_remove_salary_from_agencies_table dropped, so a call
     * could only ever have thrown — it was deleted rather than repaired. The
     * one line that matters is still pinned at the source here, because a raw
     * count renders identically to a scoped one in any schema that holds no
     * shipping or soft-deleted agency.
     */
    public function test_the_statistics_controller_does_not_count_the_raw_agencies_table(): void
    {
        $file = 'Modules/AgencyApp/Http/Controllers/Admin/AgencyStatisticController.php';

        $this->assertDoesNotMatchRegularExpression(
            '/DB::table\(\s*[\'"]agencies[\'"]\s*\)\s*->\s*count\s*\(/',
            file_get_contents(base_path($file)),
            $file . ' counts the raw agencies table again — that includes shipping agencies and deleted rows'
        );
    }

    /**
     * Value of the InfoBox whose label is "Number of agencies", read off the
     * rendered page: <h3>{{ $info }}</h3><p>{{ $name }}</p>.
     */
    private function renderedAgencyCount(): int
    {
        $response = $this->get('/admin/agency-statistic');

        $this->assertLessThan(500, $response->getStatusCode(), '/admin/agency-statistic returned ' . $response->getStatusCode());

        $label = preg_quote(__('Number of agencies'), '/');

        $this->assertMatchesRegularExpression(
            '/<h3>\s*([\d,]+)\s*<\/h3>\s*<p>\s*' . $label . '\s*<\/p>/u',
            $response->getContent(),
            'the "Number of agencies" tile is not on the page'
        );

        preg_match('/<h3>\s*([\d,]+)\s*<\/h3>\s*<p>\s*' . $label . '\s*<\/p>/u', $response->getContent(), $m);

        return (int) str_replace(',', '', $m[1]);
    }

    /**
     * Same shape as AdminScreenFatalRegressionTest::loginAsPlatformAdmin():
     * 'administrator' is what AdminRbacGuard::isSuper() accepts, and
     * AuthenticateWeb requires type='employee' on /admin/*.
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-agstat-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-AGSTAT',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => '*-' . $suffix,
            'http_method' => '', 'http_path' => '*',
            'created_at'  => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Encore\Admin\Facades\Admin::guard()->login(\App\Models\Admin::find($adminId));
    }
}
