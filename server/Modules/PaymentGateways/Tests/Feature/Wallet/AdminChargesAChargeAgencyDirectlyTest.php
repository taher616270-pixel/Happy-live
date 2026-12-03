<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-16: the platform admin charges a charge agency directly, beside the chain. The old rule (a direct charge refused while the regions
 * feature is installed, port regions.direct_agency_charge_allowed) is gone: this test answers the port false, as the regions feature does, and the
 * admin's charge still goes through. Only an account of the platform panel with add-coins-charge-agency (or *) may; a country account may not.
 */
class AdminChargesAChargeAgencyDirectlyTest extends RegressionTestCase
{
    private array $savedCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $this->savedCalls = $property->getValue();
        $calls = $this->savedCalls;
        $calls['regions.direct_agency_charge_allowed'] = ['owner' => 'admin_positions', 'fn' => fn () => false];
        $property->setValue(null, $calls);
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $property->setValue(null, $this->savedCalls);
        parent::tearDown();
    }

    private function actAs(string $type, string $roleSlug, array $permissions = []): int
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'dc_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Admin Dee', 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $role, 'permission_id' => $permission], ['created_at' => now(), 'updated_at' => now()]);
        }
        Cache::increment('admin_perm_cache_version');
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);

        return $id;
    }

    private function agency(int $coins): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'name' => 'DC-' . uniqid(), 'coins' => $coins,
            'country_id' => null, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    private function press(int $agencyId, array $payload): string
    {
        $request = Request::create('/x', 'POST', ['agency_id' => $agencyId] + $payload);
        $this->app->instance('request', $request);
        $response = (new ChargeAction2())->handle($request);
        $data = method_exists($response, 'send') ? $response->send()->getData(true) : [];

        return (string) ($data['toastr']['type'] ?? 'none');
    }

    public function test_the_admin_charges_an_agency_the_balance_rises_and_the_ledger_row_names_the_admin_and_the_note(): void
    {
        $adminId = $this->actAs('employee', 'administrator');
        $agency = $this->agency(40);

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500', 'admin_note' => 'bank transfer 77']));

        $this->assertSame(540, $this->coins($agency));
        $row = DB::table('charges')->where('user_id', $agency)->latest('id')->first();
        $this->assertNotNull($row, 'a ledger row');
        $this->assertSame(500, (int) $row->amount);
        $this->assertSame('dash', $row->charger_type);
        $this->assertSame($adminId, (int) $row->charger_id);
        $this->assertSame(540, (int) $row->balance_after);
        $this->assertSame('Admin Dee', $row->actor_name);
        $this->assertSame('bank transfer 77', $row->admin_note);
    }

    public function test_a_deduction_needs_a_reason_and_then_lowers_the_balance(): void
    {
        $this->actAs('employee', 'administrator');
        $agency = $this->agency(1000);

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'decrement', 'amount' => '100']));
        $this->assertSame(1000, $this->coins($agency));

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'decrement', 'amount' => '100', 'admin_note' => 'wrong transfer, returned']));
        $this->assertSame(900, $this->coins($agency));
    }

    public function test_an_account_without_the_capability_is_refused_and_nothing_moves(): void
    {
        $this->actAs('employee', 'plain_staff', ['add-switch-coin-recharge']);
        $agency = $this->agency(40);
        $rows = DB::table('charges')->count();

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500']));

        $this->assertSame(40, $this->coins($agency));
        $this->assertSame($rows, DB::table('charges')->count());
    }

    public function test_the_capability_alone_lets_a_staff_member_charge(): void
    {
        $this->actAs('employee', 'agency_charger', ['payment_gateways.add-coins-charge-agency']);
        $agency = $this->agency(40);

        $this->assertSame('success', $this->press($agency, ['charge_type' => 'increment', 'amount' => '60']));
        $this->assertSame(100, $this->coins($agency));
    }

    public function test_a_country_account_is_refused_even_when_it_holds_the_capability(): void
    {
        $this->actAs('country', 'country_staff', ['payment_gateways.add-coins-charge-agency', 'add-switch-coin-recharge']);
        $agency = $this->agency(40);

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500']));
        $this->assertSame(40, $this->coins($agency));
    }

    public function test_an_agency_outside_the_admins_area_is_refused_and_nothing_moves(): void
    {
        $this->actAs('employee', 'administrator');
        $agency = $this->agency(40);
        $this->mock(\App\Contracts\AdminRecordScope::class, fn ($m) => $m->shouldReceive('isIdInScope')->andReturn(false));

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500']));
        $this->assertSame(40, $this->coins($agency));
    }

    public function test_a_frozen_agency_is_refused_and_nothing_moves(): void
    {
        $this->actAs('employee', 'administrator');
        $agency = $this->agency(40);
        DB::table('agencies')->where('id', $agency)->update(['is_frozen' => 1]);
        $rows = DB::table('charges')->count();

        $this->assertSame('error', $this->press($agency, ['charge_type' => 'increment', 'amount' => '500']));
        $this->assertSame(40, $this->coins($agency));
        $this->assertSame($rows, DB::table('charges')->count());
    }

    public function test_the_engine_itself_charges_directly_with_the_regions_port_answering_false(): void
    {
        $adminId = $this->actAs('employee', 'administrator');
        $agency = $this->agency(40);

        $charge = app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)
            ->panelChargeAgency(\Modules\PaymentGateways\Entities\ShippingAgency::findOrFail($agency), 60, '0', $adminId, fn () => null, ['name' => 'Admin Dee', 'note' => 'direct']);

        $this->assertSame(100, $this->coins($agency));
        $this->assertSame('direct', $charge->fresh()->admin_note);
        $this->assertSame(100, (int) $charge->fresh()->balance_after);

        app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)
            ->ownerAdjustAgency(\Modules\PaymentGateways\Entities\ShippingAgency::findOrFail($agency), -30, $adminId, 'a correction of thirty');
        $this->assertSame(70, $this->coins($agency));
    }
}
