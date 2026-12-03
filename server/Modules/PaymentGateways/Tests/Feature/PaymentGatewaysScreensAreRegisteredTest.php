<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Features\FeatureRegistry;
use App\Features\PanelScreensRegistrar;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * PaymentGateways 1.10.129 declared the held orders screen with a `models` entry that named the Wallet's CoinLog. PanelScreensRegistrar refuses the WHOLE
 * feature for one class outside its own module ("class ... must be under Modules\PaymentGateways\"), so every PaymentGateways screen of the panel
 * (/admin/trxs, /admin/charge_values, /admin/coin-logs-reports and the new /admin/held-orders) was a 404 on a server, with every test of the feature green.
 * This composes the real manifest and opens screens as the super admin.
 */
final class PaymentGatewaysScreensAreRegisteredTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_the_feature_is_not_refused_by_the_panel_screens_registrar(): void
    {
        $registry = FeatureRegistry::make();
        $registrar = new PanelScreensRegistrar($registry);

        $registrar->compose([], []);

        $this->assertArrayNotHasKey('payment_gateways', $registrar->failed(), 'the whole feature lost its panel screens: ' . ($registrar->failed()['payment_gateways'] ?? ''));
    }

    public function test_every_screen_the_feature_declares_is_a_route_of_the_panel(): void
    {
        $missing = [];
        foreach ((array) FeatureRegistry::make()->all()['payment_gateways']['slots']['panel_screens'] as $screen) {
            if (! isset($screen['path']) || ! isset($screen['portals']['admin'])) {
                continue;
            }
            if (! collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r) => str_contains($r->uri(), (string) $screen['path']))) {
                $missing[] = $screen['id'];
            }
        }

        $this->assertSame([], $missing, 'a declared admin screen has no route');
    }

    public function test_the_super_admin_opens_the_held_orders_and_the_coin_purchases_screens(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-pg-screens-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA super', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');

        $prefix = '/' . trim((string) config('admin.route.prefix'), '/');
        foreach (['/held-orders', '/trxs', '/charge_values', '/coin-logs-reports'] as $path) {
            $this->get($prefix . $path)->assertOk();
        }
    }
}
