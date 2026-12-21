<?php

namespace Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/**
 * voice-room/meow-live-backend#399 (owner, 2026-10-01): four dead admin
 * pages/legacy copies, deleted.
 *
 * 1. /admin/commissions - CommissionController + Commission model. No live
 *    writer anywhere in app/ or Modules/ (confirmed by grep before deletion);
 *    the only other reference was a permission-mapping entry in
 *    HandleActionPolicy, removed alongside it.
 * 2. /admin/offers - OfferController + Offer model. Same shape, no reader.
 * 3. The legacy standalone /agency portal: app/Agency (AuthController,
 *    HomeController), config/agency.php, app/Classes/Agency.php and its
 *    facade (App\Classes\Facades\Agency). Its routes were never registered
 *    anywhere - route:list shows zero App\Agency\Controllers\* actions - the
 *    live agency portal is App\Admin\Controllers\AgencyControllers\* under
 *    /admin/ag. agency_base_path() (app/helpers.php), the one helper that
 *    read config('agency.route.prefix'), had zero callers and was removed
 *    too; the file itself is kept (now empty) because composer.json's
 *    autoload.files still requires it by path.
 * 4. Api\V2\Auth\RegisterController - zero routes anywhere (the live
 *    registration endpoint is Api\V1\AuthController@register, a completely
 *    different controller).
 *
 * NOT removed, despite being on the original list to check: Api\V2\Auth\
 * ResetPasswordController. Confirmed LIVE: routes/api.php:398 registers
 * POST api/account/reset_password -> ResetPasswordController@reset, with
 * rate limiting, and the controller itself is a real, current OTP/Firebase
 * password-reset flow (references the #324 security fix). Deleting it would
 * have broken a live, security-sensitive endpoint - flagged back instead of
 * silently treated as part of this deletion.
 *
 * Only code/routes/menu rows removed, per the owner's own rule - no table or
 * migration touches a row of data (commissions, offers, admin_menu's
 * historical rows are untouched; only the SEEDER that would recreate the
 * menu rows on a reseed was updated, and removeFromSection() deletes the
 * live admin_menu rows the same way the pre-existing fairluck/profiles/
 * special-id-requests removals already do in this same seeder).
 *
 * Silver (silvers.coin/silver, the Coins & Wallets menu entry) is
 * deliberately untouched - the owner's own words: "عملة هنطوّر عليها بعدين."
 */
class DeadPagesRemovedTest extends RegressionTestCase
{
    private const REMOVED_URI_PREFIXES = [
        'commissions',
        'offers',
        'preview/admin/commissions',
        'preview/admin/offers',
    ];

    private const REMOVED_CONTROLLERS = [
        'App\Admin\Controllers\CommissionController',
        'App\Admin\Controllers\OfferController',
        'App\Agency\Controllers\AuthController',
        'App\Agency\Controllers\HomeController',
        'App\Http\Controllers\Api\V2\Auth\RegisterController',
    ];

    /** Confirmed LIVE - see class docblock. Must stay registered. */
    private const STILL_LIVE_CONTROLLER = 'Modules\LoginPhone\Http\Controllers\ResetPasswordController';

    public function test_the_dead_page_routes_are_not_registered(): void
    {
        $registered = [];

        foreach (Route::getRoutes() as $route) {
            $uri = trim($route->uri(), '/');
            $action = $route->getActionName();

            $matchesUri = false;
            foreach (self::REMOVED_URI_PREFIXES as $prefix) {
                if ($uri === $prefix || str_starts_with($uri, $prefix . '/')) {
                    $matchesUri = true;
                }
            }

            $matchesController = false;
            foreach (self::REMOVED_CONTROLLERS as $controller) {
                if (str_starts_with(ltrim($action, '\\'), $controller . '@')) {
                    $matchesController = true;
                }
            }

            if ($matchesUri || $matchesController) {
                $registered[] = implode('|', $route->methods()) . ' ' . $uri . ' -> ' . $action;
            }
        }

        sort($registered);

        $this->assertSame([], $registered, "A removed dead page is still routed:\n  " . implode("\n  ", $registered));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_still_live_reset_password_endpoint_was_not_accidentally_removed(): void
    {
        if (! (\Nwidart\Modules\Facades\Module::has('LoginPhone') && \Nwidart\Modules\Facades\Module::isEnabled('LoginPhone'))) {
            $this->markTestSkipped('login_phone is not installed: its reset-password route is guarded by that feature.');
        }
        $found = false;

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with(ltrim($route->getActionName(), '\\'), self::STILL_LIVE_CONTROLLER . '@')) {
                $found = true;
                break;
            }
        }

        $this->assertTrue(
            $found,
            self::STILL_LIVE_CONTROLLER . ' is a live, security-sensitive password-reset endpoint '
            . '(routes/api.php: POST api/account/reset_password) - it must never be deleted alongside '
            . 'the genuinely dead V2 auth controllers.'
        );
    }

    public function test_the_removed_files_are_gone_from_disk(): void
    {
        foreach (self::REMOVED_CONTROLLERS as $controller) {
            $path = base_path(str_replace(['App\\', '\\'], ['app/', '/'], $controller) . '.php');

            $this->assertFileDoesNotExist($path, "{$controller} was removed; a copy on disk is one route line away from being live again.");
        }

        $this->assertFileDoesNotExist(base_path('app/Models/Commission.php'));
        $this->assertFileDoesNotExist(base_path('app/Models/Offer.php'));
        $this->assertFileDoesNotExist(base_path('app/Classes/Agency.php'));
        $this->assertFileDoesNotExist(base_path('app/Classes/Facades/Agency.php'));
        $this->assertFileDoesNotExist(base_path('config/agency.php'));
        $this->assertDirectoryDoesNotExist(base_path('app/Agency'));
        $this->assertDirectoryDoesNotExist(base_path('resources/views/agency'));
    }

    public function test_the_seeder_actively_removes_pre_existing_commissions_and_offers_menu_rows(): void
    {
        // Simulates the real case this guards against: an install that was
        // rebuilt BEFORE this change, so its admin_menu table still carries
        // the two rows from when the pages were live. Inserted under their
        // real parent sections, exactly where the old tree()/ensureSection()
        // calls used to put them.
        // The parent sections exist only after the seeder's first run (migrations alone create none), so the test builds them itself:
        // one real run on a migrated-only database (it TRUNCATEs admin_menu: an implicit commit, which is why it is done before the
        // rows below are inserted and not skipped when missing). Never a skip: a skipped guard reads as green (#466).
        if (! DB::table('admin_menu')->where('title', 'Games')->whereNull('uri')->exists()) {
            (new \Database\Seeders\AdminMenuRebuildSeeder())->run();
        }

        // those two sections are the wallet's and the banners' (they plant them when installed): a base install has neither, so the
        // fixture plants them the way an older server that had them looks
        foreach (['Coins & Wallets', 'Banners & Splash'] as $section) {
            if (! DB::table('admin_menu')->where('title', $section)->whereNull('uri')->exists()) {
                DB::table('admin_menu')->insert(['parent_id' => 0, 'order' => 900, 'title' => $section, 'icon' => 'fa-x', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $coinsWallets = DB::table('admin_menu')->where('title', 'Coins & Wallets')->whereNull('uri')->first();
        $ads = DB::table('admin_menu')->where('title', 'Banners & Splash')->whereNull('uri')->first();
        $this->assertNotNull($coinsWallets, 'fixture precondition: Coins & Wallets section must already exist.');
        $this->assertNotNull($ads, 'fixture precondition: Banners & Splash section must already exist.');

        DB::table('admin_menu')->insert([
            ['parent_id' => $coinsWallets->id, 'order' => 99, 'title' => 'Commissions', 'icon' => 'fa-percent', 'uri' => 'commissions', 'permission' => 'browse-commissions', 'created_at' => now(), 'updated_at' => now()],
            ['parent_id' => $ads->id, 'order' => 99, 'title' => 'Offers', 'icon' => 'fa-tag', 'uri' => 'offers', 'permission' => 'browse-offers', 'created_at' => now(), 'updated_at' => now()],
        ]);

        (new \Database\Seeders\AdminMenuRebuildSeeder())->run();

        $this->assertSame(
            0,
            DB::table('admin_menu')->whereIn('uri', ['commissions', 'offers'])->count(),
            'The seeder must actively remove the Commissions/Offers menu rows on an already-rebuilt install, not just skip recreating them.'
        );

        // (Silver stays - owner: a currency to be developed further - but its menu row is the WalletSilver feature's now, planted by it)
    }
}
