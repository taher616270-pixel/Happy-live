<?php

namespace Modules\AgencyApp\Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTarget;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Salim 11-20: a host's achieved target (user_target) is what his salary is worked from, so its rows are deleted by the platform admin
 * only - the generic delete of the panel refuses everyone else, the holder of the screen that lists them (user-agent-target) included.
 * Before, the generic delete named 'achieved-Target' as the owner: a permission no screen carries, so an account given it by hand could
 * delete salary rows from a screen it never saw.
 */
class AchievedTargetIsDeletedByThePlatformAdminOnlyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ut-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA UT', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function grant(Admin $admin, string ...$slugs): Admin
    {
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $admin->id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return $admin;
    }

    private function platformAdmin(): Admin
    {
        $admin = $this->admin();
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $admin;
    }

    private function achievedTarget(): int
    {
        return (int) DB::table('user_target')->insertGetId([
            'user_id' => random_int(900000000, 999999999), 'agency_id' => 1, 'target_diamonds' => 100000, 'add_month' => 10, 'add_year' => 2026,
            'target_usd' => 70, 'user_obtain' => 70, 'agency_obtain' => 7,
            'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function genericDelete(Admin $actor, int $key)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', [
                '_action' => 'Encore_Admin_Grid_Actions_Delete',
                '_model' => str_replace('\\', '_', UserTarget::class),
                '_key' => $key,
            ]);
    }

    public function test_the_holder_of_the_screen_that_lists_it_cannot_delete_an_achieved_target(): void
    {
        $row = $this->achievedTarget();
        // the screen's own permissions, and the old phantom owner too: neither opens the delete
        $actor = $this->grant($this->admin(), 'browse-user-agent-target', 'delete-user-agent-target', 'delete-achieved-Target');

        $this->genericDelete($actor, $row)->assertForbidden();

        $this->assertTrue(DB::table('user_target')->where('id', $row)->exists(), 'the salary row is still there');
    }

    /** the control: the platform admin still deletes it, so the refusal above is the rule and not a broken delete */
    public function test_the_platform_admin_deletes_an_achieved_target(): void
    {
        $row = $this->achievedTarget();

        $this->genericDelete($this->platformAdmin(), $row)->assertOk();

        $this->assertFalse(DB::table('user_target')->where('id', $row)->exists());
    }

    public function test_the_achieved_target_has_no_owner_screen_and_is_platform_only(): void
    {
        $this->assertArrayNotHasKey(UserTarget::class, HandleActionPolicy::deletePermissions(), 'no permission opens its generic delete');
        $this->assertContains(UserTarget::class, HandleActionPolicy::platformOnlyModels());
    }
}
