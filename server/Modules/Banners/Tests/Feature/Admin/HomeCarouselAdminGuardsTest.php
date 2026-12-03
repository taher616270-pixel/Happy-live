<?php

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#462: the platform admin's banner screen (Modules\Banners\Admin\Controllers\HomeCarouselController, also mounted under
 * /preview) answered to anyone who got to the URL: toggleStatus (POST /admin/home-carousel-display-toggle) never asked for a permission, and the
 * resource verbs were open to every account type the panel guard let in.
 *
 * Each case is an attack from an account that must NOT change or read the platform's banners, and it asserts the banner row/display is exactly
 * as it was. Refusals are asserted over XHR (a refusal on a browser request ends in Pjax's exit(), which would kill phpunit).
 */
class HomeCarouselAdminGuardsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    private int $bannerId;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        $this->bannerId = $this->fillRow('home_carousels', ['url' => 'QA462-banner', 'form' => 1, 'input' => 1]);
        DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $this->bannerId, 'display_type' => 'qa_strip_b', 'status' => 0, 'duration_unit' => 'hours', 'duration' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a country or region panel account is the admin_positions feature's: without its columns there is no such account to try */
    private function requireCountryAccounts(): void
    {
        if (! Schema::hasColumn('admin_users', 'country_id') || ! Schema::hasTable('countries')) {
            $this->markTestSkipped('country accounts need the admin_positions feature');
        }
    }

    /** @param  list<string>  $slugs */
    private function actor(string $type, array $slugs, ?int $countryId = null): Admin
    {
        $role = $this->adminRoleId('qa462-' . uniqid(), ['name' => 'QA462 role']);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa462-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA462 ' . $type, 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ] + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => $countryId] : []));
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function as(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');

        return $this;
    }

    private function xhr(string $method, string $uri, array $data = [])
    {
        return $this->call($method, $uri, $data, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
    }

    private function displayStatus(): int
    {
        return (int) DB::table('home_carousel_displays')->where('home_carousel_id', $this->bannerId)->where('display_type', 'qa_strip_b')->value('status');
    }

    private function toggleBody(): array
    {
        return ['home_carousel_id' => $this->bannerId, 'display_type' => 'qa_strip_b', 'status' => 1];
    }

    public function test_a_staffer_without_the_banner_permission_cannot_toggle_a_banner_on(): void
    {
        $staffer = $this->actor('employee', ['browse-bans']);

        $response = $this->as($staffer)->xhr('POST', '/admin/home-carousel-display-toggle', $this->toggleBody());

        $this->assertSame(403, $response->getStatusCode(), 'toggleStatus must ask for the banner permission');
        $this->assertSame(0, $this->displayStatus(), 'the banner display was switched on by an account that holds no banner permission');
    }

    public function test_a_staffer_who_may_only_browse_banners_cannot_toggle_one(): void
    {
        $viewer = $this->actor('employee', ['browse-banner']);

        $response = $this->as($viewer)->xhr('POST', '/admin/home-carousel-display-toggle', $this->toggleBody());

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(0, $this->displayStatus());
    }

    public function test_a_staffer_who_may_edit_banners_can_still_toggle_one(): void
    {
        $editor = $this->actor('employee', ['browse-banner', 'edit-banner']);

        $response = $this->as($editor)->xhr('POST', '/admin/home-carousel-display-toggle', $this->toggleBody());

        $this->assertSame(200, $response->getStatusCode(), 'the guard must not lock out the staffer the switch is for');
        $this->assertSame(1, $this->displayStatus());
    }

    public function test_a_switch_on_a_banner_shown_for_days_works_though_the_duration_reads_back_as_text(): void
    {
        DB::table('home_carousels')->where('id', $this->bannerId)->update(['form' => 2, 'input' => 3]);
        $editor = $this->actor('employee', ['browse-banner', 'edit-banner']);

        $response = $this->as($editor)->xhr('POST', '/admin/home-carousel-display-toggle', ['home_carousel_id' => $this->bannerId, 'display_type' => 'qa_strip_a', 'status' => 1]);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $row = DB::table('home_carousel_displays')->where('home_carousel_id', $this->bannerId)->where('display_type', 'qa_strip_a')->first();
        $this->assertSame('days', $row->duration_unit);
        $this->assertSame(3, (int) $row->duration);
    }

    public function test_a_country_account_cannot_reach_the_platform_banner_screen(): void
    {
        $this->requireCountryAccounts();
        $country = $this->fillRow('countries', ['name' => 'QA462-' . uniqid(), 'e_name' => 'QA462-EN-' . uniqid(), 'status' => '1']);
        $manager = $this->actor('country', ['browse-banner', 'edit-banner', 'delete-banner', 'create-banner'], $country);

        $toggle = $this->as($manager)->xhr('POST', '/admin/home-carousel-display-toggle', $this->toggleBody());
        $update = $this->as($manager)->xhr('PUT', "/admin/home_carousels/{$this->bannerId}", ['url' => 'QA462-HACKED']);
        $delete = $this->as($manager)->xhr('DELETE', "/admin/home_carousels/{$this->bannerId}");
        $index = $this->as($manager)->xhr('GET', '/admin/home_carousels');

        foreach (['toggle' => $toggle, 'update' => $update, 'delete' => $delete, 'index' => $index] as $what => $response) {
            $this->assertContains($response->getStatusCode(), [302, 401, 403, 404], "a country account got {$response->getStatusCode()} from the platform banner {$what}");
        }
        $this->assertSame(0, $this->displayStatus(), 'a country account switched a platform banner on');
        $this->assertSame('QA462-banner', DB::table('home_carousels')->where('id', $this->bannerId)->value('url'), 'a country account renamed a platform banner');
        $this->assertTrue(DB::table('home_carousels')->where('id', $this->bannerId)->exists(), 'a country account deleted a platform banner');
    }

    public function test_a_region_account_cannot_reach_the_platform_banner_screen(): void
    {
        $this->requireCountryAccounts();
        $manager = $this->actor('region', ['browse-banner', 'edit-banner', 'delete-banner']);

        $toggle = $this->as($manager)->xhr('POST', '/admin/home-carousel-display-toggle', $this->toggleBody());
        $delete = $this->as($manager)->xhr('DELETE', "/admin/home_carousels/{$this->bannerId}");

        foreach (['toggle' => $toggle, 'delete' => $delete] as $what => $response) {
            $this->assertContains($response->getStatusCode(), [302, 401, 403, 404], "a region account got {$response->getStatusCode()} from the platform banner {$what}");
        }
        $this->assertSame(0, $this->displayStatus());
        $this->assertTrue(DB::table('home_carousels')->where('id', $this->bannerId)->exists());
    }

    public function test_a_staffer_without_the_banner_permission_cannot_edit_or_delete_a_banner(): void
    {
        $staffer = $this->actor('employee', ['browse-bans']);

        $update = $this->as($staffer)->xhr('PUT', "/admin/home_carousels/{$this->bannerId}", ['url' => 'QA462-HACKED']);
        $delete = $this->as($staffer)->xhr('DELETE', "/admin/home_carousels/{$this->bannerId}");

        $this->assertSame(403, $update->getStatusCode());
        $this->assertSame(403, $delete->getStatusCode());
        $this->assertSame('QA462-banner', DB::table('home_carousels')->where('id', $this->bannerId)->value('url'));
        $this->assertTrue(DB::table('home_carousels')->where('id', $this->bannerId)->exists());
    }

    /**
     * The routes above are guarded by the panel's middleware; this pins that the ACTIONS carry the check themselves, so the screen stays
     * guarded wherever it is mounted (it is mounted twice, and a third mount must not need its own guard). The actions are called
     * directly, past every middleware, with an ajax request so that a refusal is a 403 and not Pjax's exit().
     */
    private function callAction(Admin $admin, string $action, array $args, array $input = [])
    {
        $request = \Illuminate\Http\Request::create('/admin/home_carousels', 'POST', $input, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
        $this->app->instance('request', $request);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin');
        \Encore\Admin\Facades\Admin::guard('admin');
        // the refusal builds the panel's error page before it answers 403: it reads $errors, which the session middleware shares on a real request
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        try {
            return app(\Modules\Banners\Admin\Controllers\HomeCarouselController::class)->{$action}(...$args);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e;
        }
    }

    public function test_the_toggle_action_refuses_a_staffer_without_the_banner_permission_by_itself(): void
    {
        $staffer = $this->actor('employee', ['browse-bans']);

        $result = $this->callAction($staffer, 'toggleStatus', [\Illuminate\Http\Request::create('/x', 'POST', $this->toggleBody())], $this->toggleBody());

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $result, 'toggleStatus ran for an account without the banner permission');
        $this->assertSame(403, $result->getStatusCode());
        $this->assertSame(0, $this->displayStatus());
    }

    public function test_the_update_action_refuses_a_staffer_without_the_banner_permission_by_itself(): void
    {
        $staffer = $this->actor('employee', ['browse-bans']);

        $result = $this->callAction($staffer, 'update', [$this->bannerId], ['url' => 'QA462-HACKED']);

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $result, 'update ran for an account without the banner permission');
        $this->assertSame('QA462-banner', DB::table('home_carousels')->where('id', $this->bannerId)->value('url'));
    }

    public function test_the_destroy_action_refuses_a_staffer_without_the_banner_permission_by_itself(): void
    {
        $staffer = $this->actor('employee', ['browse-bans']);

        $result = $this->callAction($staffer, 'destroy', [$this->bannerId]);

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $result, 'destroy ran for an account without the banner permission');
        $this->assertTrue(DB::table('home_carousels')->where('id', $this->bannerId)->exists());
    }

    public function test_the_actions_still_work_for_a_staffer_who_holds_the_permissions(): void
    {
        $editor = $this->actor('employee', ['browse-banner', 'edit-banner', 'delete-banner']);

        $toggle = $this->callAction($editor, 'toggleStatus', [\Illuminate\Http\Request::create('/x', 'POST', $this->toggleBody())], $this->toggleBody());

        $this->assertNotInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $toggle);
        $this->assertSame(1, $this->displayStatus());
    }
}
