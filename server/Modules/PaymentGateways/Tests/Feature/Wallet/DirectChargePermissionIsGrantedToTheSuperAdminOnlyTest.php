<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The migration that plants payment_gateways.add-coins-charge-agency grants it to the super admin role ONLY: a staff role, a bd, a country assistant
 * and the shipping super admin that hold add-switch-coin-recharge (the sale down the chain) do not receive it; an admin gives it by hand.
 */
class DirectChargePermissionIsGrantedToTheSuperAdminOnlyTest extends RegressionTestCase
{
    private const SLUG = 'payment_gateways.add-coins-charge-agency';

    private function role(string $slug): int
    {
        return $this->adminRoleId($slug, ['name' => $slug]);
    }

    private function grant(int $roleId, string $permission): void
    {
        $id = DB::table('admin_permissions')->where('slug', $permission)->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['slug' => $permission, 'name' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $id], ['created_at' => now(), 'updated_at' => now()]);
    }

    private function holds(int $roleId): bool
    {
        $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');

        return $id !== null && DB::table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $id)->exists();
    }

    private function migrate(): void
    {
        $migration = require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_16_100000_admin_charges_a_charge_agency_directly_permission.php');
        $migration->up();
    }

    public function test_only_the_super_admin_role_gets_it_and_a_role_holding_the_sale_permission_does_not(): void
    {
        $roles = [];
        foreach (['plain_staff', 'bd', 'country-assistant', 'shipping_super_admin'] as $slug) {
            $roles[$slug] = $this->role($slug);
            $this->grant($roles[$slug], 'add-switch-coin-recharge');
        }
        $admin = $this->role('administrator');
        DB::table('admin_role_permissions')->where('role_id', $admin)->whereIn('permission_id', DB::table('admin_permissions')->where('slug', self::SLUG)->pluck('id'))->delete();

        $this->migrate();
        $this->migrate(); // safe to run twice

        $this->assertTrue($this->holds($admin), 'the super admin role holds it');
        foreach ($roles as $slug => $id) {
            $this->assertFalse($this->holds($id), "{$slug} received it from the migration");
        }
        $this->assertSame(1, DB::table('admin_role_permissions')->where('role_id', $admin)->whereIn('permission_id', DB::table('admin_permissions')->where('slug', self::SLUG)->pluck('id'))->count());
    }
}
