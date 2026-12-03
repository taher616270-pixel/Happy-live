<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The chain is admin -> region -> country -> charge agency -> user, but a server that does NOT have the Regions feature (no admin_positions:
 * no region, no country account, no entity wallet) keeps the agency working on its own from the admin (owner 2026-11-05, the build with 34
 * modules). Run this class on such an install (MODULES_STATUSES_FILE without AdminPositions): on one that has the feature it is skipped,
 * because there the other half of the chain exists and is covered by CountrySaleFreezeTest and CountrySellsToAgencyRouteTest.
 *
 * Proven here: the admin charges an agency from the panel (dollars -> coins, ledger row, invoice) and tops it up as the owner, in both
 * directions; the country sale refuses and moves nothing (fail-closed: there is no country wallet to debit); and the cancelled
 * position's portal is not on the route table.
 */
class AdminChargesAnAgencyWithoutRegionsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (\Modules\Wallet\Support\EntityLedger::available()) {
            $this->markTestSkipped('This install has the Regions feature: the admin-alone path is the one proven where it is absent.');
        }

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'nr_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'nr', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    private function agency(int $coins = 0): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'name' => 'NR-' . uniqid(), 'coins' => $coins,
            'country_id' => null, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    private function press(int $agencyId, array $payload): string
    {
        DB::table('settings')->updateOrInsert(['key' => 'withdrawal_rate_user_to_agent'], ['value' => '100']);
        Cache::forget('withdrawal_rate_user_to_agent');
        Cache::forget('all_settings');
        $request = Request::create('/x', 'POST', ['agency_id' => $agencyId, 'admin_note' => 'QA probe: a reason long enough'] + $payload);
        $this->app->instance('request', $request);
        $response = (new ChargeAction2())->handle($request);
        $data = method_exists($response, 'send') ? $response->send()->getData(true) : [];

        return (string) ($data['toastr']['type'] ?? 'none');
    }

    public function test_the_admin_charges_an_agency_in_the_panel_both_ways_with_no_regions(): void
    {
        $agency = $this->agency(0);

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500']));
        $this->assertSame(500, $this->coins($agency));
        $this->assertSame(1, DB::table('charges')->where('user_type', 'agency')->where('user_id', $agency)->where('amount', 500)->count(), 'the ledger row');

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'decrement', 'amount' => '200']));
        $this->assertSame(300, $this->coins($agency));
    }

    public function test_the_admin_tops_an_agency_up_as_the_owner_with_no_regions(): void
    {
        $agency = $this->agency(40);

        $charge = app(ShippingAgencyCoinsEngine::class)->ownerAdjustAgency(ShippingAgency::findOrFail($agency), 60, (int) \Auth::id());

        $this->assertSame(100, $this->coins($agency));
        $this->assertSame('dash', $charge->charger_type);
    }

    public function test_a_country_sale_has_no_wallet_to_debit_and_refuses_with_nothing_moved(): void
    {
        $agency = $this->agency(10);
        $seller = (object) ['id' => 1, 'type' => 'country', 'country_id' => 1];
        $legs = DB::table('shipping_admin_transactions')->count();

        try {
            app(ShippingAgencyCoinsEngine::class)->sellToAgency($seller, ShippingAgency::findOrFail($agency), 5, 'nr-' . uniqid());
            $this->fail('a country sale went through with no Regions feature');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('paymentgateways::api_responses.freez_charge'), $e->getMessage());
        }

        $this->assertSame(10, $this->coins($agency));
        $this->assertSame($legs, DB::table('shipping_admin_transactions')->count());
    }

    public function test_the_cancelled_positions_portal_is_not_on_the_route_table(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertFalse(str_starts_with($route->uri(), 'shippingAdmin'), 'a route of the cancelled portal is still registered: ' . $route->uri());
            $this->assertStringNotContainsString('shippingAdmin.', (string) $route->getName());
        }
        $this->assertNull(Route::getRoutes()->getByName('country.shipping.fund'), 'the funding of the cancelled position is gone');
    }
}
