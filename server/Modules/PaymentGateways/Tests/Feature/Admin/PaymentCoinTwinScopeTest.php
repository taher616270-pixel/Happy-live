<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The create door on the Recharge Center screen (admin/payment-coins,
 * package_type=user).
 *
 * PaymentCoinPackageTypeScopeTest pins read/edit/delete: findScoped() keeps
 * either twin from resolving a row belonging to the other package_type. Create
 * was never covered by that, because there is no id to scope yet -- the
 * package_type of a new row came straight from the request.
 *
 * The screen declared `$form->hidden('package_type')->default('user')`, which
 * reads like a constraint and is not one: a hidden input is client-supplied,
 * and Form::prepare() merges the raw request over the field defaults. So a role
 * holding only `payment-coin` could POST `package_type=shipping_agency` and
 * author a row on the shipping-agency screen -- a screen its permission set was
 * deliberately split away from on 2026-09-01. The mirror image of the hole
 * closed in the shipping twin by 6b97cf4.
 *
 * The DB column defaults to 'user', so a green here is only meaningful because
 * the request explicitly asks for 'shipping_agency': the default cannot produce
 * the expected value on its own, only the saving() hook can.
 */
class PaymentCoinTwinScopeTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    /**
     * An operator whose role carries the payment-coin permission set and
     * nothing else -- specifically not shipping-agency-payment-coin, and not
     * the '*' wildcard. This is the actor the 2026-09-01 split was written to
     * confine to one screen.
     */
    private function loginAsRechargeCenterOperator(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-pc-twin-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-PC-Twin',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-recharge-center-' . $suffix);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // admin_permissions.slug carries a UNIQUE index, and the payment-coin
        // set is seeded by PermissionTypeSeeder -- which now runs on every test
        // boot (tests/CreatesApplication.php, since 1dbb727c) exactly as it runs
        // on every deploy. A blind insert therefore dies with
        // '1062 Duplicate entry browse-payment-coin' on ANY provisioned
        // database: the whole production fleet, and this suite as of that
        // commit. Reuse the seeded row when it is there -- the id is all the
        // grant below needs, and binding the role to the REAL slug the panel
        // enforces is closer to production than a QA duplicate would have been.
        foreach (['browse', 'show', 'create', 'edit', 'delete'] as $verb) {
            $slug = $verb . '-payment-coin';

            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name'        => 'QA ' . $verb . ' payment-coin ' . $suffix,
                    'slug'        => $slug,
                    'http_method' => '', 'http_path' => '',
                    'created_at'  => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function storePackage(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->post('/admin/payment-coins', $payload + [
            'status'   => 1,
            '_token'   => csrf_token(),
        ]);
    }

    public function test_recharge_center_operator_cannot_author_a_shipping_agency_package(): void
    {
        $this->loginAsRechargeCenterOperator();

        $title = 'qa-twin-' . uniqid();

        $this->storePackage([
            'title'        => $title,
            'package_type' => 'shipping_agency',
        ]);

        $created = PaymentCoin::where('title', $title)->first();

        $this->assertNotNull($created, 'The Recharge Center create form did not store a row at all.');

        $this->assertSame(
            'user',
            $created->package_type,
            'A role holding only payment-coin authored a package onto the shipping-agency screen.'
        );
    }

    /**
     * The row must not only carry the right package_type, it must also be
     * invisible to the screen it tried to reach -- which is the same thing said
     * from the other side, and the assertion that would still catch a fix that
     * wrote some third value.
     */
    public function test_the_smuggled_package_never_appears_on_the_shipping_screen(): void
    {
        $this->loginAsRechargeCenterOperator();

        $title = 'qa-twin-' . uniqid();

        $before = PaymentCoin::where('package_type', 'shipping_agency')->count();

        $this->storePackage([
            'title'        => $title,
            'package_type' => 'shipping_agency',
        ]);

        $this->assertSame(
            $before,
            PaymentCoin::where('package_type', 'shipping_agency')->count(),
            'The shipping-agency screen gained a package authored from the Recharge Center.'
        );
    }

    /**
     * The legitimate path is untouched: the screen still creates its own rows.
     */
    public function test_the_screen_still_creates_its_own_packages(): void
    {
        $this->loginAsRechargeCenterOperator();

        $title = 'qa-twin-' . uniqid();

        $this->storePackage([
            'title'        => $title,
            'package_type' => 'user',
        ]);

        $created = PaymentCoin::where('title', $title)->first();

        $this->assertNotNull($created, 'The Recharge Center can no longer create its own packages.');
        $this->assertSame('user', $created->package_type);
    }
}
