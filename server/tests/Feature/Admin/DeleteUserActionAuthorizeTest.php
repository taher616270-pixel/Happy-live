<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Encore\Admin\Auth\Database\Administrator as AdminAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Admin\Actions\DeleteUser;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** DeleteUser protected the target by role name only; a custom role holding `*` is a platform admin whatever it is called. */
class DeleteUserActionAuthorizeTest extends TestCase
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

    private function account(array $slugs, ?string $roleSlug = null): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'du_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'du', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($roleSlug ?? 'du-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($id);
    }

    /** The row _handle_action_ resolves from _key is the configured users model, not the actor's class. */
    private function target(array $slugs, ?string $roleSlug = null): AdminAccount
    {
        return AdminAccount::findOrFail($this->account($slugs, $roleSlug)->id);
    }

    public function test_a_delete_auth_users_account_cannot_delete_an_account_whose_custom_role_holds_the_wildcard(): void
    {
        $this->assertFalse((new DeleteUser())->authorize($this->account(['delete-auth-users']), $this->target(['*'], 'custom-star-' . uniqid())));
    }

}
