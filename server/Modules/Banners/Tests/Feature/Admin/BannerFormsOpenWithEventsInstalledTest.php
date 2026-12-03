<?php

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\BannerEventTargets;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * With a feature that announced a kind of event the splash create form offers the event choice (and the carousel form its kind). It used to be a radio with a cascade, and the panel's radio
 * is a subclass the cascade script does not know: the page died with "Invalid form field type".
 */
class BannerFormsOpenWithEventsInstalledTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;
    use OpensTheHomeTabs;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        Cache::put('host_agency', 1);
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->calls = $property->getValue();
        // the kind is announced by the feature that owns its page: this is a made-up one, offered on both forms
        BannerEventTargets::announce('qa_kind', 'qa', 'qa kind label', [BannerEventTargets::CAROUSEL, BannerEventTargets::SPLASH]);
        // the events feature may be installed on this server and own the port: the test answers in its place, and the tearDown puts it back
        $without = $this->calls;
        unset($without['event_spotlight.previous_winner_card']);
        $property->setValue(null, $without);
        FeatureCalls::register('event_spotlight.previous_winner_card', 'qa', fn (string $type) => ['avatars/a.jpg', 'avatars/b.jpg', 'Lina', 'Omar']);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    private function actor(array $slugs): Admin
    {
        $role = $this->adminRoleId('qaevents-' . uniqid(), ['name' => 'QA events role']);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qaevents-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA events', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_splash_create_page_opens_and_offers_the_event_choice(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->actor(['browse-splash', 'create-splash']), 'admin')->get('/admin/banners/create')->assertOk()->getContent();

        $this->assertStringContainsString('name="is_event"', $html);
        $this->assertStringContainsString('value="qa_kind"', $html);
        $this->assertStringContainsString('qa kind label', $html);
    }

    public function test_the_carousel_create_page_opens_and_offers_the_event_choice(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->actor(['browse-banner', 'create-banner']), 'admin')->get('/admin/home_carousels/create')->assertOk()->getContent();

        $this->assertStringContainsString('value="event"', $html);
        $this->assertStringContainsString('value="qa_kind"', $html);
    }

    public function test_the_carousel_event_choice_reads_arabic_from_the_banners_own_keys(): void
    {
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->actor(['browse-banner', 'create-banner']), 'admin')->get('/admin/home_carousels/create?locale=ar')->assertOk()->getContent();

        $this->assertStringContainsString('نوع الحدث', $html);
        $this->assertStringContainsString('qa kind label', $html);
    }
}
