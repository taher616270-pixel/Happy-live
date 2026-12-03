<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Admin\Controllers\Screens\PortalUsersController;
use App\Admin\Support\PortalProfile;
use App\Admin\Support\ProfileTabs;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * The profile of an app user in the country / region / BD portals is ONE page: the kit's profile header over a tab strip, and the body of the
 * active tab only. The features' tabs (ProfileTabs, surfaces portal-profile / portal-profile-manager) make the strip (the wallet has none there: a portal account sees the money
 * of its own account only); a tab nobody registered has no button and no body, a BD never gets a manager tab, a tab behind a permission is hidden without it.
 */
class PortalProfilePageTest extends AgencyRegressionTestCase
{
    use ProvisionsAdminRbac;

    /** @var array the registry as the application booted it, put back after each test */
    private array $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = (new \ReflectionClass(ProfileTabs::class))->getStaticPropertyValue('tabs');
    }

    protected function tearDown(): void
    {
        (new \ReflectionClass(ProfileTabs::class))->setStaticPropertyValue('tabs', $this->registry);
        parent::tearDown();
    }

    private function clearPortalTabs(): void
    {
        $registry = $this->registry;
        unset($registry[ProfileTabs::SURFACE_PORTAL], $registry[ProfileTabs::SURFACE_PORTAL_MANAGER]);
        (new \ReflectionClass(ProfileTabs::class))->setStaticPropertyValue('tabs', $registry);
    }

    /**
     * The account may open every screen: the profile asks for show-users and each tab for its own permission, and the role of that name carries none of them on a database
     * that was seeded without its permissions (a BD account here had no role at all). The test is about what the page DRAWS, so the account is given the wildcard itself.
     */
    private function allowEverything(int $adminId): void
    {
        DB::table('admin_role_users')->updateOrInsert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId], ['created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $adminId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
    }

    private function regionAdmin(): array
    {
        $countryId = (int) DB::table('countries')->insertGetId(['name' => 'QA-PP-' . uniqid(), 'e_name' => 'QA-PP-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pp-region-' . $suffix, 'password' => bcrypt('x'), 'name' => 'QA-PP-REGION', 'type' => 'region', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->allowEverything($adminId);
        $regionId = DB::table('regions')->insertGetId(['name' => 'QA-PP-REGION-' . $suffix, 'manager_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);

        return [Admin::findOrFail($adminId), $this->makeUser(['country_id' => $countryId])];
    }

    /** the page as the controller builds it and the view draws it */
    private function show(string $portal, Admin $admin, User $user, array $query = []): string
    {
        View::share('errors', new ViewErrorBag());
        Auth::login($admin);
        Auth::guard('admin')->login($admin);
        app()->instance('request', Request::create('/portal/users/profile/' . $user->id, 'GET', $query));

        $content = $this->portalScreen($portal)->show($user->id, new Content());
        $view = (function () {
            return $this->view;
        })->call($content);

        return view($view['view'], $view['data'])->render();
    }

    /** the one users screen as a portal draws it: the base class with that portal's key (the features' controllers are aliases of it) */
    private function portalScreen(string $portal): PortalUsersController
    {
        $screen = new class extends PortalUsersController {};
        (function (string $key) {
            $this->portalKey = $key;
        })->call($screen, $portal);

        return $screen;
    }

    private function tabKeys(string $html): array
    {
        preg_match_all('/<a [^>]*href="\?tab=([a-z0-9-]+)"/', $html, $m);

        return $m[1];
    }

    public function test_the_page_is_the_kit_header_over_the_tab_strip_and_the_wallet_has_no_money_tab_on_it(): void
    {
        [$admin, $user] = $this->regionAdmin();
        $this->clearPortalTabs();
        ProfileTabs::register('qa-only', 'qa', 'qa only', fn () => '<i id="qa-only-body"></i>', null, 10, [ProfileTabs::SURFACE_PORTAL]);

        $html = $this->show('region', $admin, $user);

        $this->assertStringContainsString('pnl-profile', $html, 'the kit profile header');
        $this->assertSame(['qa-only'], $this->tabKeys($html), 'only the feature tab: the charge reports and the coin log are not the wallet\'s to draw here');
        $this->assertStringContainsString('class="pnl-tab is-active"', $html);
        $this->assertStringNotContainsString('Charge Reports', $html);
        $this->assertStringNotContainsString('tab-btn', $html, 'no data-target tab switcher');
        $this->assertStringNotContainsString('id="Add_model"', $html, 'the dead days modal is gone');
    }

    /** the owner's decision: a portal account sees no balance and no amount of another account: the page answers and carries the user, never his coins (the BD portal is not here: it is removed) */
    public function test_a_region_page_carries_the_user_and_none_of_his_coins(): void
    {
        foreach (['region' => $this->regionAdmin()] as $portal => [$admin, $user]) {
            DB::table('users')->where('id', $user->id)->update(['coin_balance' => 7654321, 'name' => 'QA-PP-OWNER-' . $portal]);

            foreach ([[], ['tab' => 'charge'], ['tab' => 'user-coins']] as $query) {
                $html = $this->show($portal, $admin, $user, $query);

                $this->assertStringContainsString('QA-PP-OWNER-' . $portal, $html, "{$portal} " . json_encode($query) . ': the page is drawn with the user');
                foreach (['7654321', '7,654,321', '7.65M', '7.7M'] as $needle) {
                    $this->assertStringNotContainsString($needle, $html, "{$portal} " . json_encode($query) . ": the balance of another account ({$needle})");
                }
            }
        }
    }

    public function test_a_feature_tab_joins_the_strip_in_its_order_and_only_the_active_body_is_drawn(): void
    {
        [$admin, $user] = $this->regionAdmin();
        $this->clearPortalTabs();
        ProfileTabs::register('qa-early', 'qa', 'qa early', fn () => '<i id="qa-early-body"></i>', null, 10, [ProfileTabs::SURFACE_PORTAL]);
        ProfileTabs::register('qa-late', 'qa', 'qa late', fn () => '<i id="qa-late-body"></i>', null, 90, [ProfileTabs::SURFACE_PORTAL]);

        $html = $this->show('region', $admin, $user, ['tab' => 'qa-late']);

        $this->assertSame(['qa-early', 'qa-late'], $this->tabKeys($html));
        $this->assertStringContainsString('id="qa-late-body"', $html);
        $this->assertStringNotContainsString('id="qa-early-body"', $html, 'a tab that is not the active one is not drawn');
    }

    public function test_an_unknown_tab_opens_the_default_one(): void
    {
        [$admin, $user] = $this->regionAdmin();
        $this->clearPortalTabs();
        ProfileTabs::register('earnings', 'qa', 'prof_reports', fn () => '<i id="qa-earnings-body"></i>', null, 40, [ProfileTabs::SURFACE_PORTAL_MANAGER]);

        $html = $this->show('region', $admin, $user, ['tab' => 'nonsense']);

        $this->assertStringContainsString('id="qa-earnings-body"', $html, 'a country / region opens on the earnings when the feature is there');
    }

    public function test_a_tab_behind_a_permission_is_hidden_without_it(): void
    {
        [$admin, $user] = $this->regionAdmin();
        $this->clearPortalTabs();
        ProfileTabs::register('qa-gated', 'qa', 'qa gated', fn () => '<i id="qa-gated-body"></i>', 'qa-permission-nobody-has', 30, [ProfileTabs::SURFACE_PORTAL_MANAGER]);
        // the region admin of this test holds '*': give the check a plain admin instead
        $plain = new class($admin) {
            public function __construct(private $admin) {}

            public function can(string $p): bool
            {
                return false;
            }
        };

        $tabs = PortalProfile::tabs('region', $user, $plain);

        $this->assertArrayNotHasKey('qa-gated', $tabs);
        $this->assertArrayHasKey('qa-gated', PortalProfile::tabs('region', $user, $admin), 'the all-powerful admin has it');
    }

    public function test_the_active_tab_is_the_requested_one_else_the_portals_first_choice_else_the_charge_reports(): void
    {
        $tabs = ['packs' => [], 'earnings' => [], 'charge' => []];

        $this->assertSame('packs', PortalProfile::active($tabs, 'packs', 'region'));
        $this->assertSame('earnings', PortalProfile::active($tabs, null, 'region'));
        $this->assertSame('packs', PortalProfile::active($tabs, null, 'bd'));
        $this->assertSame('earnings', PortalProfile::active($tabs, ['x'], 'country'), 'an array is not a tab');
        $this->assertSame('charge', PortalProfile::active(['charge' => []], 'earnings', 'region'));
    }

    public function test_every_tab_the_features_registered_at_boot_renders_its_body_on_the_region_page(): void
    {
        [$admin, $user] = $this->regionAdmin();
        // a tab is drawn only while the switch of the feature that owns it is on (FeatureSwitch::ownerOn): the owners of every tab registered for the portals are switched on here
        foreach (array_unique(array_merge(array_values(ProfileTabs::registered(ProfileTabs::SURFACE_PORTAL)), array_values(ProfileTabs::registered(ProfileTabs::SURFACE_PORTAL_MANAGER)))) as $owner) {
            DB::table('app_features')->updateOrInsert(['slug' => $owner], ['name' => $owner, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        \Illuminate\Support\Facades\Cache::flush();

        $keys = $this->tabKeys($this->show('region', $admin, $user));
        // no 'earnings' here: the profile of a country or region portal carries no money (agencies 1.7.13)
        foreach (['packs', 'vips', 'level', 'gift-log', 'user-agency'] as $featureTab) {
            $this->assertContains($featureTab, $keys, "the {$featureTab} tab is registered by its feature (the strip has: " . implode(', ', $keys) . ')');
        }

        foreach ($keys as $key) {
            $html = $this->show('region', $admin, $user, ['tab' => $key]);
            $this->assertStringContainsString('class="pnl-tab is-active"', $html, "{$key}: it is the active tab");
            $this->assertGreaterThan(2000, strlen($html), "{$key}: its body is drawn");
        }
    }
}
