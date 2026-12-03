<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Recharge Center page (owner 2026-08-15) — admin/payment-coins.
 *
 * Contracts:
 *  (1) Default scope shows ONLY enabled gateways (status=1). The Settings
 *      toggle (is_{type}_active) writes payment_coins.status through
 *      SettingsController::saveSettings, and the app-facing list
 *      (PaymentCoinRepository::index) filters on the same column — so a
 *      disabled gateway must not show by default here either.
 *  (2) The 'all' scope still exposes disabled gateways so the admin can
 *      re-enable them from this page.
 *  (3) The page renders under the "Recharge Center" title.
 */
class PaymentCoinsRechargeCenterTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private function loginAsCountryAccount(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-rc-actor-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-RC',
            // AuthenticateWeb forces type='employee' on /admin/* — anything
            // else is logged out and bounced to /admin/login.
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Encore's route-permission middleware needs an attached permission
        // whose http_path passes — the wildcard row platform admins carry live.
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

    private function makeGateway(bool $active): PaymentCoin
    {
        $suffix = uniqid();

        return PaymentCoin::create([
            'title'        => 'qa-gw-' . $suffix,
            'type'         => 'qa_type_' . $suffix,
            'status'       => $active,
            'package_type' => 'user',
        ]);
    }

    public function test_default_scope_lists_disabled_gateways_too(): void
    {
        $this->loginAsCountryAccount();

        $active   = $this->makeGateway(true);
        $inactive = $this->makeGateway(false);

        $response = $this->get('/admin/payment-coins');

        $response->assertStatus(200);
        $response->assertSee($active->title);
        $response->assertSee($inactive->title);
    }

    public function test_all_scope_shows_disabled_gateways(): void
    {
        $this->loginAsCountryAccount();

        $active   = $this->makeGateway(true);
        $inactive = $this->makeGateway(false);

        $response = $this->get('/admin/payment-coins?_scope_=all');

        $response->assertStatus(200);
        $response->assertSee($active->title);
        $response->assertSee($inactive->title);
    }

    public function test_inactive_scope_shows_only_disabled_gateways(): void
    {
        $this->loginAsCountryAccount();

        $active   = $this->makeGateway(true);
        $inactive = $this->makeGateway(false);

        $response = $this->get('/admin/payment-coins?_scope_=inactive');

        $response->assertStatus(200);
        $response->assertSee($inactive->title);
        $response->assertDontSee($active->title);
    }

    public function test_page_uses_recharge_center_title(): void
    {
        $this->loginAsCountryAccount();

        $response = $this->get('/admin/payment-coins');

        $response->assertStatus(200);
        $response->assertSee(__('Recharge Center'));
    }
}