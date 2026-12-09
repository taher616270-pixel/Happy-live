<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The country and region portals run on a route group that carried no RBAC
 * guard, so a controller there was only as safe as its own checks. Several had
 * none: update() called $this->form()->update($id) directly, skipping
 * MainController::update() and with it Permission::check(), against a form
 * bound to an unscoped model resolved by raw id.
 *
 * On AgencyUserController that form carries a writable password field, so it
 * was an account takeover of any user on the platform from any portal login.
 * On AppearChargerAgencyController it reassigned ownership of any shipping
 * agency. These pin both shut, and pin that in-scope access still works.
 */
class PortalCrossTenantWriteGuardTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'countries', 'agencies'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeCountry(string $tag): int
    {
        return DB::table('countries')->insertGetId([
            'name' => 'QA-PXT-' . $tag . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A portal admin of $type scoped to $countryId, logged in on both guards. */
    private function loginPortalAdmin(string $type, int $countryId): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pxt-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-PXT-ADMIN', 'type' => $type, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = Admin::find($adminId);
        \Encore\Admin\Facades\Admin::guard()->login($admin);
        Auth::login($admin);

        return $admin;
    }

    private function makeHost(int $countryId): User
    {
        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)
            ->update(['country_id' => $countryId, 'is_host' => 1]);

        return User::findOrFail($user->id);
    }

    private function guard(object $controller, string $method, $id): void
    {
        $ref = new \ReflectionMethod($controller, $method);
        $ref->setAccessible(true);
        $ref->invoke($controller, $id);
    }

    // -- the takeover --------------------------------------------------------

    public function test_country_admin_cannot_reach_a_user_from_another_country(): void
    {
        $own = $this->makeCountry('OWN');
        $foreign = $this->makeCountry('FOREIGN');

        $victim = $this->makeHost($foreign);
        $originalHash = DB::table('users')->where('id', $victim->id)->value('password');

        $this->loginPortalAdmin('country', $own);

        try {
            $this->guard(
                app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController::class),
                'authorizeUser',
                $victim->id
            );
            $this->fail('A user outside the tenancy must not be reachable.');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->assertStringContainsString('not found', strtolower($e->getMessage()));
        }

        $this->assertSame(
            $originalHash,
            DB::table('users')->where('id', $victim->id)->value('password'),
            'The password of a user outside the portal tenancy must be untouched.'
        );
    }

    public function test_region_admin_cannot_reach_a_user_from_another_country(): void
    {
        $own = $this->makeCountry('R-OWN');
        $foreign = $this->makeCountry('R-FOREIGN');

        $victim = $this->makeHost($foreign);

        $this->loginPortalAdmin('region', $own);

        try {
            $this->guard(
                app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController::class),
                'authorizeUser',
                $victim->id
            );
            $this->fail('A user outside the region tenancy must not be reachable.');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->assertStringContainsString('not found', strtolower($e->getMessage()));
        }
    }

    public function test_a_host_inside_the_tenancy_still_passes_the_guard(): void
    {
        $own = $this->makeCountry('OWN-OK');
        $mine = $this->makeHost($own);

        $this->loginPortalAdmin('country', $own);

        $this->guard(
            app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController::class),
            'authorizeUser',
            $mine->id
        );

        $this->assertTrue(true, 'An in-scope host must pass the guard.');
    }

    // -- shipping agency ownership -------------------------------------------

    public function test_country_admin_cannot_reach_a_shipping_agency_from_another_country(): void
    {
        $own = $this->makeCountry('S-OWN');
        $foreign = $this->makeCountry('S-FOREIGN');

        // Shipping agencies are rows in `agencies` with type = 2 (see
        // ShippingAgency::$table and ShippingAgencyScope) — there is no
        // separate table.
        $foreignAgencyId = $this->insertAgency([
            'type' => 2,
            'country_id' => $foreign,
            'name' => 'QA-PXT-foreign-' . uniqid(),
        ]);

        $this->loginPortalAdmin('country', $own);

        try {
            $this->guard(
                app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class),
                'authorizeShippingAgency',
                $foreignAgencyId
            );
            $this->fail('A shipping agency in another country must not be reachable.');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->assertStringContainsString('not found', strtolower($e->getMessage()));
        }
    }
}
