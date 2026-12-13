<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Controllers\MainController;
use App\Models\Admin;
use Encore\Admin\Controllers\AdminController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;

/**
 * voice-room/meow-live-backend#1045 P1-2. EnforceResourcePermission only attaches to MainController subclasses, so a resource screen that
 * extends the vendor AdminController gets update()/destroy() from the framework with no permission check behind them. On the charges
 * ledger that meant any staff account could rewrite or delete a charge row.
 *
 * Two pins: (1) nothing in the panel rewrites or deletes a charges ledger row, for anyone including a super admin (the userscharg screen was removed; its URL is a 404); (2) no NEW resource screen with
 * write routes may extend the vendor AdminController - the list below is the known debt and may only shrink.
 */
class ChargesLedgerAppendOnlyAndAdminControllerGateTest extends RegressionTestCase
{
    /** Controllers that extend the vendor AdminController and have store/update/destroy routes today. Remove a line when it is fixed; never add one. */
    private const KNOWN_DEBT = [
        'App\Admin\Controllers\AdminUserController',
        'Modules\Invitation\Admin\Controllers\InvitationSettingsController',
        'Encore\Admin\Controllers\LogController',
        'Modules\AgencyApp\Http\Controllers\web\RecommendationAgencyController',
        'Modules\AdminPositions\Country\Http\Controllers\Portal\CountryPortalAdminUserController',
        'Modules\AdminPositions\Region\Http\Controllers\RegionPortalAdminUserController',
    ];

    private function superAdmin(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'ledger-sa-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'SA', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
        Auth::shouldUse('admin');
    }

    private function ledgerRow(): int
    {
        $u = $this->makeUser(['coin_balance' => 0]);

        return (int) DB::table('charges')->insertGetId([
            'charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $u->id, 'user_type' => 'user',
            'amount' => 10, 'usd' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_super_admin_cannot_delete_a_charges_ledger_row_there_is_no_route_for_it(): void
    {
        Queue::fake();
        $id = $this->ledgerRow();
        $this->superAdmin();

        $this->delete('/admin/userscharg/' . $id, ['_token' => csrf_token()])->assertNotFound();

        $this->assertTrue(DB::table('charges')->where('id', $id)->exists());
    }

    public function test_a_super_admin_cannot_rewrite_a_charges_ledger_row_there_is_no_route_for_it(): void
    {
        Queue::fake();
        $id = $this->ledgerRow();
        $this->superAdmin();

        $this->put('/admin/userscharg/' . $id, ['amount' => 999999, '_token' => csrf_token()])->assertNotFound();

        $this->assertEquals(10, DB::table('charges')->where('id', $id)->value('amount'));
    }

    public function test_no_new_resource_screen_extends_the_vendor_admin_controller(): void
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@')) {
                continue;
            }
            [$class, $method] = explode('@', $action);
            $class = ltrim($class, '\\');   // a module screen is registered absolute (leading backslash)
            if (in_array($method, ['store', 'update', 'destroy'], true) && class_exists($class)
                && is_subclass_of($class, AdminController::class) && ! is_subclass_of($class, MainController::class)) {
                $found[$class] = true;
            }
        }
        $found = array_keys($found);
        sort($found);

        $new = array_values(array_diff($found, self::KNOWN_DEBT));
        $this->assertSame([], $new, 'a resource screen with write routes extends the vendor AdminController: EnforceResourcePermission does not attach to it, so its update/destroy have no permission check. Extend MainController with a permission_name.');

        // a debt of a feature that is not installed here has no route to be found: it is absent, not fixed
        $present = array_filter(self::KNOWN_DEBT, fn (string $class) => preg_match('/\AModules\\\\(\w+)\\\\/', $class, $m) !== 1 || Module::isEnabled($m[1]));
        $fixed = array_values(array_diff($present, $found));
        $this->assertSame([], $fixed, 'these are no longer vendor-AdminController screens: remove them from KNOWN_DEBT so the list keeps shrinking');
    }

    /** #1045 P3-3: a retried request after a timeout must not charge twice, so every agency/owner charge door carries the idempotency middleware. */
    public function test_every_agency_and_owner_charge_door_is_idempotent(): void
    {
        $doors = [
            'api/agencies/charge-agency' => 'charge.agency_to_another',
            'api/agencies/charge_co_for_users' => 'charge.send_money',
            'api/agencies/charge_dollar_for_owner' => 'charge.dollar_for_owner',
            'api/agencies/charge_to' => 'charge.to',
            'api/rooms/charge_dollar_for_owner' => 'charge.room_owner_dollar',
        ];
        $byUri = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('POST', $route->methods(), true)) {
                $byUri[$route->uri()] = $route->gatherMiddleware();
            }
        }
        // the rooms' door exists where the rooms are installed; anywhere else there is no door to guard
        if (! Module::isEnabled('RoomTarget')) {
            unset($doors['api/rooms/charge_dollar_for_owner']);
        }
        foreach ($doors as $uri => $key) {
            $this->assertArrayHasKey($uri, $byUri, $uri);
            $this->assertContains('idempotent:' . $key, $byUri[$uri], "{$uri} can charge twice on a retried request");
        }
    }
}
