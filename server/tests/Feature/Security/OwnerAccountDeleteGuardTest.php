<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The model-layer refusal to delete a platform-admin (owner) account must run BEFORE HasPermissions' own deleting listener
 * detaches the roles and permissions; otherwise a delete of a freshly loaded owner passes (no roles left to see).
 */
class OwnerAccountDeleteGuardTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_deleting_a_freshly_loaded_owner_is_refused_and_changes_nothing(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'owner_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'owner', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'x', 'slug' => 'owner-guard-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $fresh = Admin::find($id);
        $this->assertFalse($fresh->relationLoaded('roles'), 'the roles must not be loaded: that is the shape that slipped through');

        foreach ([1, 2] as $attempt) {
            try {
                Admin::find($id)->delete();
                $this->fail("attempt {$attempt}: the owner account was deleted");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            $this->assertTrue(DB::table('admin_users')->where('id', $id)->whereNull('deleted_at')->exists(), "attempt {$attempt}: soft-deleted");
            $this->assertTrue(DB::table('admin_role_users')->where('user_id', $id)->where('role_id', $roleId)->exists(), "attempt {$attempt}: role detached");
            $this->assertTrue(DB::table('admin_user_permissions')->where('user_id', $id)->where('permission_id', $permissionId)->exists(), "attempt {$attempt}: permission detached");
        }
    }

    public function test_an_ordinary_account_is_still_deleted_and_its_grants_go(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'plain_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'plain', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('owner-guard-plain-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        Admin::find($id)->delete();

        $this->assertFalse(DB::table('admin_users')->where('id', $id)->whereNull('deleted_at')->exists());
        $this->assertFalse(DB::table('admin_role_users')->where('user_id', $id)->exists());
    }
}
