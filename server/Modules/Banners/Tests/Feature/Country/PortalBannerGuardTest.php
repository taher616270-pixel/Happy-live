<?php

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Which guard answers `auth()` inside the /country portal (measured 2026-09-15).
 *
 * config/auth.php:17 names 'web' as the default guard and every portal
 * controller calls bare `auth()->user()`, which reads as "the portal reads the
 * wrong guard and the banner screens are dead". It is not what happens.
 * App\Http\Middleware\AuthenticateWeb::handle() opens with
 *
 *     \config(['auth.defaults.guard' => 'admin']);
 *
 * and that middleware is mounted as 'admin.auth' on the /country and /region
 * route groups. AuthManager::guard(null) resolves its name through
 * getDefaultDriver() on every call, so from the first line of that middleware
 * to the end of the request `auth()` IS the admin guard. The switch is
 * per-request and leaves config/auth.php alone, which is why the API and the
 * app's own 'web' sessions keep their default.
 *
 * These tests pin that behaviour rather than the config file, because the
 * config file has never been the thing that decides it. The login here is
 * deliberately NOT actingAs(): Laravel's actingAs calls
 * AuthManager::shouldUse($guard), which sets the default guard itself and would
 * hide the very thing under test. The admin guard is given a user and the
 * default guard is put back to 'web' -- exactly the state a real portal request
 * starts in.
 *
 * Fixture note: superadmin_banner_requests.user_id is FK-constrained to
 * users(id) while every writer stores an admin_users id, so the country account
 * and a users row are created with the SAME id. Without that the insert dies
 * with SQLSTATE 1452 and the test would be measuring a different defect.
 */
class PortalBannerGuardTest extends TestCase
{
    use DatabaseTransactions;

    private int $countryId;
    private int $accountId;
    private int $bannerId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        foreach (['countries', 'admin_users', 'users', 'home_carousels', 'banner_country', 'superadmin_banner_requests'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        Queue::fake();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        // EntityWalletService::debit() is fail-closed on the entity-layer
        // freeze switch: Common::stopSwitch() returns TRUE when the setting is
        // absent from both stores, so an unseeded database freezes the wallet
        // and the debit throws before anything under test is reached.
        DB::table('settings')->updateOrInsert(
            ['key' => 'country_entity_stop_charge'],
            ['value' => '0']
        );

        $this->countryId = (int) DB::table('countries')->insertGetId([
            'name' => 'QA-PG-' . uniqid(), 'e_name' => 'QA-PG', 'coins' => 1000000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $sharedId = max(
            ((int) DB::table('users')->max('id')) + 1000,
            ((int) DB::table('admin_users')->max('id')) + 1000
        );

        DB::table('users')->insert([
            'id' => $sharedId, 'name' => 'QA-PG-user',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_users')->insert([
            'id' => $sharedId, 'email' => 'qa-pg-country-' . uniqid(),
            'password' => bcrypt('x'), 'name' => 'QA-PG-country',
            'type' => 'country', 'country_id' => $this->countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->accountId = $sharedId;

        $this->bannerId = (int) DB::table('home_carousels')->insertGetId([
            'img' => 'qa/banner.png', 'enable' => 1, 'type' => 'normal', 'input' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('banner_country')->insert([
            'home_carousel_id' => $this->bannerId,
            'country_id'       => $this->countryId,
        ]);
    }

    /**
     * Sign the country account in the way the portal's own AuthController does
     * -- on the 'admin' guard, with the application default left at 'web'.
     */
    private function loginAsCountryAccount(): void
    {
        Auth::guard('admin')->setUser(Admin::find($this->accountId));
        Auth::shouldUse('web');

        $this->assertSame(
            'web',
            config('auth.defaults.guard'),
            'the fixture must start from the real application default, or it proves nothing'
        );
    }

    public function test_the_admin_auth_middleware_makes_bare_auth_the_admin_guard(): void
    {
        $this->loginAsCountryAccount();

        $this->assertNull(
            auth()->user(),
            'outside the portal middleware the default guard is web, which holds nobody'
        );

        $seen = null;
        app('router')->post('qa-portal-guard-probe', function () use (&$seen) {
            $seen = auth()->user();

            return response()->json(['id' => $seen?->id]);
        })->middleware(['web', 'admin.auth', 'portal.type:country,sub_country']);

        $this->post('qa-portal-guard-probe')->assertOk();

        $this->assertNotNull($seen, 'auth()->user() was null inside a /country-style request');
        $this->assertSame($this->accountId, (int) $seen->id);
        $this->assertInstanceOf(Admin::class, $seen);
    }
}
