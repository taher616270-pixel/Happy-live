<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\Admin as AdminAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The devices history screen is gated by `browse-users-devices` alone (not by being the administrator): a role that holds exactly
 * that permission opens it, a role that holds a different one is turned away.
 */
final class DeviceHistoryScreenPermissionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function adminWith(string $permissionSlug): AdminAccount
    {
        $permissionId = DB::table('admin_permissions')->where('slug', $permissionSlug)->value('id')
            ?? DB::table('admin_permissions')->insertGetId([
                'name' => $permissionSlug, 'slug' => $permissionSlug, 'http_method' => '', 'http_path' => '',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        $roleId = $this->adminRoleId('zein-' . uniqid(), ['name' => 'only ' . $permissionSlug]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'zein-perm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Z', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        return AdminAccount::find($adminId);
    }

    public function test_a_role_with_only_users_devices_opens_the_screen(): void
    {
        $this->actingAs($this->adminWith('browse-users-devices'), 'admin');

        $this->assertSame(200, $this->get('/admin/user-devices-histories')->getStatusCode());
    }

    /** a denied panel page exits while it renders, so each role opens the screen in its own process (the rows are committed, then removed) */
    private function open(AdminAccount $admin): string
    {
        $p = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('Modules/SwitchAccount/Tests/Fixtures/switch-account/open-admin-screen.php'), (string) $admin->id, '/admin/user-devices-histories'], base_path(), [
            'DB_DATABASE' => (string) DB::connection()->getDatabaseName(),
            'APP_ENV' => 'testing',
        ], null, 300);
        $p->run();

        return $p->getOutput();
    }

    public function test_only_the_role_that_holds_users_devices_sees_the_grid(): void
    {
        DB::rollBack();
        $made = [];
        try {
            $allowed = $this->adminWith('browse-users-devices');
            $denied = $this->adminWith('browse-free-users');
            $made = [$allowed->id, $denied->id];

            $this->assertStringContainsString('name="device_token"', $this->open($allowed), 'the role with users-devices opens the grid');
            $this->assertStringNotContainsString('name="device_token"', $this->open($denied), 'a role without it never sees the grid');
        } finally {
            foreach ($made as $id) {
                $roleIds = DB::table('admin_role_users')->where('user_id', $id)->pluck('role_id');
                DB::table('admin_role_users')->where('user_id', $id)->delete();
                DB::table('admin_role_permissions')->whereIn('role_id', $roleIds)->delete();
                DB::table('admin_roles')->whereIn('id', $roleIds)->delete();
                DB::table('admin_users')->where('id', $id)->delete();
            }
            DB::beginTransaction();
        }
    }
}
