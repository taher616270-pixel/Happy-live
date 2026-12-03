<?php

namespace Modules\Events\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Panel smoke on the demo: GET admin/weekly-cp/{id} answered 500 ("Method WeeklyCpController::detail does not exist"):
 * show() called a detail() that was never written.
 *
 * @group panel-smoke
 */
class WeeklyCpShowPageTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(array $permissionSlugs): Admin
    {
        $suffix = uniqid();
        $tag = 'weekly-cp-show';

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'weekly-cp-show',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId($tag . '-' . $suffix, ['name' => $tag]),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('admin_role_users')->where('user_id', $adminId)->value('role_id');

        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::find($adminId);
    }

    public function test_the_show_page_of_a_weekly_cp_round_opens(): void
    {
        $round = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => '2026-09-01', 'end_date' => '2026-09-07']);

        $response = $this->actingAs($this->admin(['*']), 'admin')->get('/admin/weekly-cp/' . $round->id);

        $response->assertOk();
        $this->assertStringContainsString('2026', $response->getContent());
    }

    public function test_a_round_that_is_not_there_is_a_404_not_a_500(): void
    {
        $this->actingAs($this->admin(['*']), 'admin')->get('/admin/weekly-cp/987654321')->assertNotFound();
    }

    public function test_an_account_without_show_weekly_cp_gets_the_same_403_for_a_round_that_exists_and_one_that_does_not(): void
    {
        $round = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => '2026-09-01', 'end_date' => '2026-09-07']);
        $employee = $this->admin(['browse-weekly-cp']);

        $existing = $this->actingAs($employee, 'admin')->get('/admin/weekly-cp/' . $round->id);
        $missing = $this->actingAs($employee, 'admin')->get('/admin/weekly-cp/987654321');

        $existing->assertForbidden();
        $missing->assertForbidden();
    }
}
