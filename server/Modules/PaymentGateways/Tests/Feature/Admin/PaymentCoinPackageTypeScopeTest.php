<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * admin/payment-coins (package_type=user, the Recharge Center) and
 * admin/shipping-agency-payment-coins (package_type=shipping_agency) are twin
 * controllers over ONE table. Their permissions were deliberately split on
 * 2026-09-01 (migration split_shipping_agency_payment_coin_permission) so the
 * owner could grant one screen without the other.
 *
 * The split renamed the gate but never scoped the rows: every per-id action
 * resolved a bare PaymentCoin::find($id), so either screen would happily open,
 * edit, toggle or delete a row belonging to the other package_type as long as
 * you typed its id in the URL. The separation the migration was written to
 * create did not actually exist. Identical code in both twins, so a diff
 * between them showed nothing.
 *
 * These guards pin both directions.
 */
class PaymentCoinPackageTypeScopeTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private function loginAsPlatformAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-pc-scope-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-PC',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function makePackage(string $packageType): PaymentCoin
    {
        $suffix = uniqid();

        return PaymentCoin::create([
            'title'        => 'qa-pkg-' . $suffix,
            'type'         => 'qa_type_' . $suffix,
            'status'       => 1,
            'package_type' => $packageType,
        ]);
    }

    public function test_shipping_screen_cannot_open_a_user_package(): void
    {
        $this->loginAsPlatformAdmin();
        $userPackage = $this->makePackage('user');

        $this->get('/admin/shipping-agency-payment-coins/' . $userPackage->id . '/edit')
            ->assertStatus(404);
    }

    public function test_user_screen_cannot_open_a_shipping_package(): void
    {
        $this->loginAsPlatformAdmin();
        $shippingPackage = $this->makePackage('shipping_agency');

        $this->get('/admin/payment-coins/' . $shippingPackage->id . '/edit')
            ->assertStatus(404);
    }

    public function test_shipping_screen_cannot_toggle_a_user_gateway(): void
    {
        $this->loginAsPlatformAdmin();
        $userPackage = $this->makePackage('user');

        // The grid's status switch posts exactly this: an inline update on the
        // resource route. Flipping a user-facing gateway off is what the split
        // was supposed to make impossible from this screen.
        $this->put('/admin/shipping-agency-payment-coins/' . $userPackage->id, [
            'status'    => 0,
            '_editable' => 1,
        ])->assertStatus(404);

        $this->assertEquals(
            1,
            (int) PaymentCoin::find($userPackage->id)->status,
            'A user-facing payment gateway was disabled through the shipping-agency screen.'
        );
    }

    public function test_each_screen_still_opens_its_own_rows(): void
    {
        $this->loginAsPlatformAdmin();

        $this->get('/admin/payment-coins/' . $this->makePackage('user')->id . '/edit')
            ->assertStatus(200);

        $this->get('/admin/shipping-agency-payment-coins/' . $this->makePackage('shipping_agency')->id . '/edit')
            ->assertStatus(200);
    }
}
