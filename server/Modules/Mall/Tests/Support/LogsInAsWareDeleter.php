<?php

namespace Modules\Mall\Tests\Support;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * An admin who holds delete-wares and nothing else, with the store's switch open: the delete guard must work for the ordinary holder of the
 * permission, not only a super admin. The test class uses ProvisionsAdminRbac (adminRoleId).
 */
trait LogsInAsWareDeleter
{
    protected function openTheStoreAndLogInAsWareDeleter(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');

        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-wiu-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-WIU', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', 'delete-wares')->value('id') ?? DB::table('admin_permissions')->insertGetId([
            'name' => 'Delete wares', 'slug' => 'delete-wares', 'http_method' => '', 'http_path' => '',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-wiu-role-' . substr(md5((string) $id), 0, 8));
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['user_id' => $id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);

        Auth::shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($id));
    }

    /**
     * The administrator role (the wildcard permission): for a test that reaches panel screens of several features, each with its own
     * delete-<screen> permission. A refused permission exits the process inside the panel's Pjax handler, so a test that walks screens
     * logs in as the person who may use all of them.
     */
    protected function openTheStoreAndLogInAsSuperAdmin(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');

        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-wiu-super-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-WIU-SUPER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['user_id' => $id, 'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();

        Auth::shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->login(Admin::findOrFail($id));
    }

    protected function qaWare(array $extra = []): int
    {
        return DB::table('wares')->insertGetId($extra + [
            'name' => 'qa-wiu-ware-' . uniqid(), 'get_type' => 2, 'type' => 4, 'price' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
