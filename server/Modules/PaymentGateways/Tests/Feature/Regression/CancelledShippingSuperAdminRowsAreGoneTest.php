<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The cancelled shipping super admin position leaves no role, permission or menu row behind on an old install, and never takes a held role,
 * an account or a balance with it.
 */
class CancelledShippingSuperAdminRowsAreGoneTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_05_200000_remove_the_cancelled_shipping_super_admin_rows.php');
    }

    private function permission(string $slug): int
    {
        // an install that has the shipping-agency feature already holds the permission of another feature this test keeps: it is the one that is used
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{role:int, perms:int[], menu:int, keep:int} */
    private function oldInstall(): array
    {
        $role = (int) DB::table('admin_roles')->insertGetId(['name' => 'Shipping Super Admin', 'slug' => 'shipping_super_admin', 'created_at' => now(), 'updated_at' => now()]);
        $perms = array_map(fn ($s) => $this->permission($s), [
            'browse-shipping-super-admin-wallet', 'create-shipping-super-admin-wallet', 'browse-shipping-super-admin-accounts', 'create-shipping-super-admin-accounts',
        ]);
        $keep = $this->permission('browse-shipping-agency');
        foreach ([...$perms, $keep] as $p) {
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $p]);
        }
        $menu = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 1, 'title' => 'Shipping Super Admins', 'icon' => 'x', 'uri' => 'shipping-super-admins', 'permission' => 'shipping-super-admin-accounts']);
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $menu]);

        return ['role' => $role, 'perms' => $perms, 'menu' => $menu, 'keep' => $keep];
    }

    public function test_an_old_install_loses_the_role_the_permissions_and_the_menu_row_of_the_position(): void
    {
        $w = $this->oldInstall();

        $this->migration()->up();

        $this->assertSame(0, DB::table('admin_permissions')->whereIn('id', $w['perms'])->count(), 'the position permissions');
        $this->assertSame(0, DB::table('admin_role_permissions')->whereIn('permission_id', $w['perms'])->count(), 'their role links');
        $this->assertSame(0, DB::table('admin_menu')->where('id', $w['menu'])->count(), 'the menu row');
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $w['menu'])->count(), 'its role links');
        $this->assertSame(0, DB::table('admin_roles')->where('id', $w['role'])->count(), 'the role nobody holds');
        $this->assertSame(1, DB::table('admin_permissions')->where('id', $w['keep'])->count(), 'a permission of another feature is not touched');
    }

    public function test_a_role_an_account_still_holds_is_kept_with_its_holder_and_other_permissions(): void
    {
        $w = $this->oldInstall();
        $admin = (int) DB::table('admin_users')->insertGetId(['password' => bcrypt('x'), 'name' => 'QA', 'type' => 'shipping_super_admin', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $w['role'], 'user_id' => $admin]);

        $this->migration()->up();

        $this->assertSame(1, DB::table('admin_roles')->where('id', $w['role'])->count(), 'a held role is kept');
        $this->assertSame(1, DB::table('admin_role_users')->where('role_id', $w['role'])->where('user_id', $admin)->count(), 'the account keeps its role');
        $this->assertSame(1, DB::table('admin_users')->where('id', $admin)->count(), 'no account is touched');
        $this->assertSame(0, DB::table('admin_permissions')->whereIn('id', $w['perms'])->count(), 'the permission rows go anyway');
        $this->assertSame(1, DB::table('admin_role_permissions')->where('role_id', $w['role'])->where('permission_id', $w['keep'])->count(), 'the held role keeps its other permissions');
    }

    public function test_it_is_idempotent_and_a_fresh_install_has_nothing_to_remove(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(0, DB::table('admin_permissions')->where('slug', 'like', '%-shipping-super-admin%')->count());
        $this->assertSame(0, DB::table('admin_roles')->where('slug', 'shipping_super_admin')->count());
        $this->assertSame(0, DB::table('admin_menu')->where('uri', 'like', '%shipping-super-admin%')->count());
    }
}
