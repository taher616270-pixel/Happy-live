<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Two agencies pages a panel employee opened with no permission at all: the agencies statistics (platform-wide counts and earnings,
 * GET admin/agency-statistic, its own index with no check) and the list of the recommendation agencies (GET admin/recommendation-agencies:
 * its middleware gated only the national-id pages). The central RBAC guard gates writes, not reads, so the page's own check is the gate.
 */
final class AgencyPanelPagesNeedTheirPermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (! DB::table('app_features')->where('slug', 'agencies')->where('status', 1)->exists()) {
            DB::table('app_features')->updateOrInsert(['slug' => 'agencies'], ['status' => 1, 'updated_at' => now()]);
        }
    }

    /** an employee holding exactly $slugs (an unrelated write permission keeps the central view-only rule out of the way) */
    private function employee(array $slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'agp_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'agp', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('agp-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (array_merge($slugs, ['edit-rooms']) as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    public static function pages(): array
    {
        return [
            'statistics' => ['/admin/agency-statistic', 'agencies.browse-statistics'],
            'recommendation agencies' => ['/admin/recommendation-agencies', 'agencies.browse-recommendation-agencies'],
        ];
    }

    /** @dataProvider pages */
    public function test_an_employee_without_the_permission_is_refused(string $uri, string $permission): void
    {
        $employee = $this->employee(['browse-agencies', 'show-recommendation-agencies']);

        $this->actingAs($employee, 'admin')->get($uri)->assertStatus(403);
    }

    /** @dataProvider pages */
    public function test_the_holder_of_the_permission_opens_the_page(string $uri, string $permission): void
    {
        $this->actingAs($this->employee([$permission]), 'admin')->get($uri)->assertOk()->assertDontSee('laravel-admin-exception-trace', false);
    }

    /** @dataProvider pages */
    public function test_the_platform_admin_opens_the_page(string $uri, string $permission): void
    {
        $this->actingAs($this->employee(['*']), 'admin')->get($uri)->assertOk()->assertDontSee('laravel-admin-exception-trace', false);
    }

    /** @dataProvider pages */
    public function test_the_permission_is_declared_by_the_feature(string $uri, string $permission): void
    {
        $declared = array_column(json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true)['slots']['panel_permissions'], 'key');

        $this->assertContains($permission, $declared);
    }
}
