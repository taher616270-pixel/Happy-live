<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\PaymentGateways\Admin\Controllers\PaymentCoinController;
use Modules\PaymentGateways\Admin\Controllers\ShippingAgencyPaymentCoinController;
use Illuminate\Support\Facades\DB;

/**
 * The Recharge Center packages screen and the shipping-agency payment coins
 * screen shared one permission_name, so an admin granted the first silently
 * got the second. They are separate permissions now; this pins both the split
 * and the promise the migration makes about it — nobody loses access.
 */
class ShippingAgencyPaymentCoinPermissionTest extends RegressionTestCase
{
    public function test_the_two_screens_no_longer_share_a_permission_name(): void
    {
        $recharge = (new PaymentCoinController())->permission_name;
        $shipping = (new ShippingAgencyPaymentCoinController())->permission_name;

        $this->assertSame('payment-coin', $recharge);
        $this->assertNotSame(
            $recharge,
            $shipping,
            'Two unrelated screens sharing a permission_name means the owner cannot grant one without the other.'
        );
    }

    public function test_every_shipping_permission_exists_alongside_its_recharge_twin(): void
    {
        foreach (['browse', 'create', 'delete', 'edit', 'show'] as $method) {
            $this->assertNotNull(
                DB::table('admin_permissions')->where('slug', $method . '-shipping-agency-payment-coin')->value('id'),
                "the {$method} permission for the shipping screen must exist, or the screen is unreachable for everyone."
            );
        }
    }

    public function test_the_split_left_no_role_worse_off(): void
    {
        foreach (['browse', 'create', 'delete', 'edit', 'show'] as $method) {
            $oldId = DB::table('admin_permissions')->where('slug', $method . '-payment-coin')->value('id');
            $newId = DB::table('admin_permissions')->where('slug', $method . '-shipping-agency-payment-coin')->value('id');

            $oldRoles = DB::table('admin_role_permissions')->where('permission_id', $oldId)->pluck('role_id')->sort()->values();
            $newRoles = DB::table('admin_role_permissions')->where('permission_id', $newId)->pluck('role_id')->sort()->values();

            $this->assertEmpty(
                $oldRoles->diff($newRoles)->all(),
                "a role holding {$method}-payment-coin must keep the shipping screen it could already reach."
            );
        }
    }
}
