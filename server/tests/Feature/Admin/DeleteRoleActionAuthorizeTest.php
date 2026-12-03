<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Admin\Actions\DeleteRole;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** DeleteRole::authorize was `true` for any platform panel account: the delete button's endpoint resolves the role by id. */
class DeleteRoleActionAuthorizeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }
    }

    private function employee(array $slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'dr_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'dr', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('dr-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    private function role(string $slug)
    {
        $class = config('admin.database.roles_model');
        $role = new $class();
        $role->forceFill(['slug' => $slug, 'name' => $slug]);
        $role->exists = true;
        $role->setRawAttributes(['id' => 999999, 'slug' => $slug, 'name' => $slug], true);

        return $role;
    }

    public function test_a_platform_employee_without_delete_roles_cannot_delete_a_role(): void
    {
        $this->assertFalse((new DeleteRole())->authorize($this->employee(['browse-roles']), $this->role('some-custom-role')));
    }

}
