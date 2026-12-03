<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Logs a platform administrator (the '*' permission) into the panel guard, for tests that call a panel controller method directly.
 * A feature's approve/reject endpoints refuse an anonymous caller (abort_unless on Admin::user()), so a test that settles a
 * request without logging anybody in is refused with 403 before it reaches the money.
 *
 * Needs ProvisionsAdminRbac (adminRoleId) on the test class.
 */
trait LogsInPanelAdministrator
{
    protected function logInPanelAdministrator(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-Administrator',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        if (! DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! DB::table('users')->where('id', $adminId)->exists()) {
            User::factory()->create(['id' => $adminId, 'uid' => (string) random_int(10000000, 99999999)]);
        }

        $admin = Admin::find($adminId);
        \Encore\Admin\Facades\Admin::guard()->login($admin);

        return $admin;
    }
}
