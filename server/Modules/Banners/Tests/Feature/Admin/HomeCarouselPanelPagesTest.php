<?php

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Entities\HomeCarousel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\TestCase;

/** The platform admin's banner pages as the panel draws them: the grid with its placement switches, the form, and what a save writes. */
class HomeCarouselPanelPagesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;
    use OpensTheHomeTabs;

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
        $this->bannerId = $this->fillRow('home_carousels', ['url' => 'QA-pages', 'img' => 'banners/qa.webp', 'form' => 1, 'input' => 2, 'type' => 'normal']);
    }

    private function actor(string $type, array $slugs, ?int $countryId = null): Admin
    {
        $role = $this->adminRoleId('qapages-' . uniqid(), ['name' => 'QA pages role']);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qapages-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA pages ' . $type, 'type' => $type,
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

    private function editor(): Admin
    {
        return $this->actor('employee', ['browse-banner', 'create-banner', 'edit-banner']);
    }

    public function test_the_grid_draws_a_kit_switch_per_placement_without_inline_style(): void
    {
        DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $this->bannerId, 'display_type' => 'qa_strip_a', 'status' => 1, 'duration_unit' => 'lifetime', 'duration' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->as($this->editor())->get('/admin/home_carousels')->assertOk()->getContent();

        $this->assertStringContainsString('data-home-carousel-id="' . $this->bannerId . '"', $html);
        $this->assertStringContainsString('data-display-type="qa_strip_a"', $html);
        $this->assertMatchesRegularExpression('/data-display-type="qa_strip_a"[^>]*checked/', $html, 'the home top placement is on');
        $this->assertDoesNotMatchRegularExpression('/data-display-type="discover"[^>]*checked/', $html);
        $this->assertStringNotContainsString('margin-bottom:20px', $html);
        $this->assertStringNotContainsString("object-fit: cover; display: block", $html);
    }

    public function test_the_form_offers_the_placements_and_the_country_picker_from_the_countries(): void
    {
        if (! FeatureCalls::has('countries.enabled')) {
            $this->markTestSkipped('needs the countries of the profile feature');
        }

        $html = $this->as($this->editor())->get('/admin/home_carousels/create')->assertOk()->getContent();

        $this->assertStringContainsString('name="display_at[]"', $html);
        $this->assertStringContainsString('name="country_ids[]"', $html);
        $this->assertStringNotContainsString('name="countries[]"', $html);
    }

    public function test_saving_the_form_writes_exactly_the_chosen_placements_and_countries(): void
    {
        if (! FeatureCalls::has('countries.names') || ! Schema::hasTable('countries')) {
            $this->markTestSkipped('needs the countries of the profile feature');
        }
        $egypt = $this->fillRow('countries', ['name' => 'QA-Egypt', 'e_name' => 'QA-Egypt', 'status' => '1']);
        DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $this->bannerId, 'display_type' => 'in_room', 'status' => 1, 'duration_unit' => 'hours', 'duration' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->as($this->editor())->xhr('PUT', '/admin/home_carousels/' . $this->bannerId, [
            'form' => 2, 'input' => 3, 'enable' => 'on', 'type' => 'normal', 'sort' => 1,
            'display_at' => ['', 'qa_strip_a', 'qa_strip_b'], 'country_ids' => ['', (string) $egypt, '999999991'],
        ]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $banner = HomeCarousel::with('displays', 'countryRows')->findOrFail($this->bannerId);
        $offered = $banner->displays->where('display_type', '!=', 'in_room');
        $this->assertEqualsCanonicalizing(['qa_strip_a', 'qa_strip_b'], $offered->pluck('display_type')->all());
        $this->assertSame(['days', 'days'], $offered->pluck('duration_unit')->all());
        // a place an old server kept (the in-room one) is no longer offered by this form: saving leaves its row as it was
        $kept = $banner->displays->firstWhere('display_type', 'in_room');
        $this->assertNotNull($kept);
        $this->assertSame(['hours', 2], [$kept->duration_unit, (int) $kept->duration]);
        $this->assertSame([$egypt], $banner->country_ids, 'an id the countries feature does not know is not kept');
        $this->assertNotSame('0', Cache::get('home_carousels_ver', '0'), 'the app cache is invalidated');
    }

    public function test_the_requests_grid_and_the_splash_grid_draw_kit_badges_not_bootstrap_text_colours(): void
    {
        $admin = $this->actor('employee', ['browse-country-banners', 'browse-splash']);
        $requester = $this->actor('employee', ['browse-banner']);
        foreach (['pending', 'approved', 'rejected'] as $status) {
            $this->fillRow('superadmin_banner_requests', ['user_id' => $requester->id, 'home_carousel_id' => $this->bannerId, 'coins_deducted' => 0, 'status' => $status, 'notes' => 'display_qa_strip_a', 'hours' => 1]);
        }

        $html = $this->as($admin)->get('/admin/country-banner-requests')->assertOk()->getContent();

        $this->assertStringContainsString('pnl-badge', $html);
        $this->assertStringNotContainsString('class="text-warning"', $html);
        $this->assertStringNotContainsString('class="text-success"', $html);
        $this->assertStringNotContainsString('class="text-danger"', $html);

        $this->as($admin)->get('/admin/banners')->assertOk();
    }
}
