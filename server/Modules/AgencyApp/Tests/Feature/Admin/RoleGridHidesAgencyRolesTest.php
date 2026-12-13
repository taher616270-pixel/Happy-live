<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Admin\Support\PortalRoles;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The roles screen (admin/auth/roles) keeps the two agency roles out of its list (agency staff are managed from the agencies, not as
 * panel roles); the users screens keep the same two out of their role pickers. Both read PortalRoles::hiddenSlugs() (U4 moved the list
 * there from RoleControllerNew), so emptying that list must show the roles again.
 */
class RoleGridHidesAgencyRolesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;
    use \Modules\AgencyApp\Tests\Concerns\RegistersSystemRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerSystemRoles();
    }

    private function loginAdmin(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rg-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA RG', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    private function slugCells(string $html): array
    {
        preg_match_all('#<td[^>]*column-slug[^>]*>\s*([^<\s][^<]*?)\s*</td>#', $html, $m);

        return array_map('trim', $m[1]);
    }

    public function test_the_two_agency_roles_are_not_listed_on_the_roles_screen_and_a_normal_role_is(): void
    {
        $this->loginAdmin();
        $this->assertSame(['agency', 'agency-owner'], PortalRoles::hiddenSlugs());
        foreach (['agency', 'agency-owner', 'qa-visible-role'] as $slug) {
            // a platform-level role (admin_id null), the only kind this grid lists
            DB::table('admin_roles')->where('id', $this->adminRoleId($slug))->update(['admin_id' => null]);
        }

        $slugs = $this->slugCells($this->get('/admin/auth/roles?per_page=100')->assertOk()->getContent());

        $this->assertContains('qa-visible-role', $slugs, 'the grid was not read (no slug cells)');
        $this->assertNotContains('agency', $slugs);
        $this->assertNotContains('agency-owner', $slugs);
    }

    public function test_the_users_screens_role_picker_keeps_the_same_two_out(): void
    {
        $this->assertSame(['agency', 'agency-owner'], PortalRoles::hiddenSlugs());
        $this->assertStringContainsString('PortalRoles::hiddenSlugs()', file_get_contents(base_path('app/Admin/Controllers/EncorUsersController.php')));
        $this->assertStringContainsString('PortalRoles::hiddenSlugs()', file_get_contents(base_path('app/Admin/Controllers/RoleControllerNew.php')));
    }
}
