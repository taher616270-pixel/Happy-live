<?php

namespace Modules\Family\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Family\Database\Factories\FamilyFactory;
use Modules\Family\Entities\FamilyReport;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The Family Reports page opens for an employee who has the permission the menu and the roles screen give for it, and for nobody without it. */
class FamilyReportsPageOpensForItsPermissionTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-report-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA report',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-report-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "{$slug} is a permission the feature installs");
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function open(Admin $who)
    {
        return $this->actingAs($who, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/family-reports');
    }

    public function test_the_permission_of_the_page_opens_it_and_shows_the_reports(): void
    {
        $family = FamilyFactory::new()->create(['name' => 'QaReportedFamily']);
        $reporter = (int) DB::table('users')->insertGetId(['name' => 'QaReporter', 'uid' => (string) random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()]);
        FamilyReport::query()->create(['family_id' => $family->id, 'reporter_id' => $reporter, 'reason' => FamilyReport::REASONS[0]]);

        $page = $this->open($this->employeeWith(['families.browse-reports']));

        $page->assertOk();
        $this->assertStringContainsString('QaReportedFamily', $page->getContent());
    }

    public function test_an_employee_without_it_is_refused(): void
    {
        $this->open($this->employeeWith(['browse-families']))->assertStatus(403);
        $this->open($this->employeeWith([]))->assertStatus(403);
    }
}
