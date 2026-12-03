<?php

namespace Modules\Events\Tests\Feature;

use App\Models\Admin;
use App\Models\AppFeature;
use App\Support\BannerEventTargets;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The REAL carousel form of the banners panel, with the events and their three add-ons installed and open: it offers the four kinds they announce
 * (event, weekly_star, charge_event, weekly_cp), each with its translated name, and nothing is made up by the test.
 */
class EventsBannerFormOffersTheRealKindsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private const SLUGS = ['events', 'weekly_star', 'charge_king', 'event_weekly_cp'];

    /** kind => the English name its owner gives it */
    private const KINDS = ['event' => 'Events', 'weekly_star' => 'Weekly star', 'charge_event' => 'Recharge event', 'weekly_cp' => 'Weekly CP'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('host_agency', 1);
        foreach (self::SLUGS as $slug) {
            AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            Cache::forget("app_feature_status_{$slug}");
        }
        FeatureSwitch::flush();
    }

    protected function tearDown(): void
    {
        foreach (self::SLUGS as $slug) {
            Cache::forget("app_feature_status_{$slug}");
        }
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function actor(): Admin
    {
        $role = $this->adminRoleId('qaevkinds-' . uniqid(), ['name' => 'QA event kinds role']);
        foreach (['browse-banner', 'create-banner'] as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qaevkinds-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA event kinds', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_carousel_form_offers_the_four_real_kinds(): void
    {
        $labels = BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL);
        foreach (array_keys(self::KINDS) as $kind) {
            $this->assertArrayHasKey($kind, $labels, "{$kind} is announced for the carousel");
        }

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->actor(), 'admin')->get('/admin/home_carousels/create')->assertOk()->getContent();

        $this->assertStringContainsString('value="event"', $html, 'the event choice itself');
        foreach (self::KINDS as $kind => $english) {
            $this->assertStringContainsString('value="' . $kind . '"', $html, "the form offers {$kind}");
            $this->assertStringContainsString($english, $html, "and names it {$english}");
        }
    }
}
