<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner rule: the admin gives his staff permissions out of his own. A staff member who holds the role / account management permissions but
 * not permission X must not be able to give X to himself or to anyone else: through the role form, a direct POST, an edit of the role his
 * own account holds, or an account he creates or edits.
 */
class StaffCannotGrantThemselvesPermissionsTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    private int $staffId;

    private int $staffRoleId;

    private int $missingPermissionId;

    private int $wildcardId;

    private function permission(string $slug): int
    {
        $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        return (int) ($id ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->staffRoleId = $this->adminRoleId('qa-role-manager', ['name' => 'QA role manager', 'type' => 'admin']);
        foreach (['browse-roles', 'create-roles', 'edit-roles', 'delete-roles', 'browse-auth-users', 'create-auth-users', 'edit-auth-users'] as $slug) {
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $this->staffRoleId, 'permission_id' => $this->permission($slug), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->missingPermissionId = $this->permission('qa-x-permission');
        $this->wildcardId = $this->permission('*');

        $this->staffId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-staff-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA staff', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->staffRoleId, 'user_id' => $this->staffId, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->actingAs(Admin::findOrFail($this->staffId), 'admin');
    }

    /** an AJAX call that is not Pjax: the vendor's permission page answers 403 instead of exit()ing the test process */
    private function ajax(): static
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    private function holds(int $roleId, int $permissionId): bool
    {
        return DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();
    }

    public function test_the_role_form_does_not_hand_out_a_permission_the_staff_member_lacks(): void
    {
        $this->ajax()->post('/admin/auth/roles', ['name' => 'QA grabbed role', 'permissions_all' => $this->missingPermissionId . ',' . $this->wildcardId])->assertForbidden();

        $role = DB::table('admin_roles')->where('name', 'QA grabbed role')->value('id');
        $this->assertFalse($role && ($this->holds((int) $role, $this->missingPermissionId) || $this->holds((int) $role, $this->wildcardId)), 'a new role was given permissions the creator does not have');
    }

    public function test_editing_the_role_of_his_own_account_does_not_add_a_permission(): void
    {
        $this->ajax()->put('/admin/auth/roles/' . $this->staffRoleId, ['name' => 'QA role manager', 'permissions_all' => $this->missingPermissionId . ',' . $this->wildcardId])->assertForbidden();

        $this->assertFalse($this->holds($this->staffRoleId, $this->missingPermissionId));
        $this->assertFalse($this->holds($this->staffRoleId, $this->wildcardId));
    }

    public function test_an_account_he_edits_or_creates_does_not_get_a_role_he_could_not_have(): void
    {
        $other = $this->adminRoleId('qa-other-role', ['name' => 'QA other', 'type' => 'admin']);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $other, 'permission_id' => $this->missingPermissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->ajax()->put('/admin/auth/users/' . $this->staffId, ['name' => 'QA staff', 'roles' => [$this->staffRoleId, $other]])->assertForbidden();
        $this->ajax()->post('/admin/auth/users', ['name' => 'QA made', 'email' => 'qa-made-' . uniqid() . '@example.test', 'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x', 'roles' => [$other]])->assertForbidden();

        $this->assertFalse(DB::table('admin_role_users')->where('user_id', $this->staffId)->where('role_id', $other)->exists());
        $this->assertFalse(DB::table('admin_role_users')->where('role_id', $other)->exists());
    }
}
