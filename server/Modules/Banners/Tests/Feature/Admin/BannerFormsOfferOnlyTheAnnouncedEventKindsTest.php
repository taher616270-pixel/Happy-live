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
 * The kinds of event a banner can open are announced by the features that own the pages: with none announced the forms offer no event choice and name no kind, even when the events feature answers; a kind shows only on the forms its owner named.
 */
class BannerFormsOfferOnlyTheAnnouncedEventKindsTest extends TestCase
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
        // the events feature is on and answers, but no feature announced a kind of event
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

    private function pages(): array
    {
        $this->app['auth']->forgetGuards();
        $carousel = $this->actingAs($this->actor(['browse-banner', 'create-banner']), 'admin')->get('/admin/home_carousels/create')->assertOk()->getContent();
        $this->app['auth']->forgetGuards();
        $splash = $this->actingAs($this->actor(['browse-splash', 'create-splash']), 'admin')->get('/admin/banners/create')->assertOk()->getContent();

        return [$carousel, $splash];
    }

    public function test_when_no_feature_announced_a_kind_the_forms_offer_no_event_and_name_no_kind(): void
    {
        $this->assertTrue(\Modules\Banners\Services\BannerLinks::eventsAvailable(), 'the events port answers');
        [$carousel, $splash] = $this->pages();

        $this->assertStringNotContainsString('value="event"', $carousel);
        $this->assertStringNotContainsString('name="is_event"', $splash);
        $this->assertStringNotContainsString('name="event_type"', $carousel);
        $this->assertStringNotContainsString('name="event_type"', $splash);
        foreach (['weekly_star', 'charge_event', 'event_period', 'weekly_cp', 'cp_event'] as $kind) {
            $this->assertStringNotContainsString($kind, $carousel);
            $this->assertStringNotContainsString($kind, $splash);
        }
    }

    public function test_a_kind_is_offered_on_the_forms_its_owner_named_and_on_no_other(): void
    {
        BannerEventTargets::announce('qa_only_splash', 'qa', 'qa splash label', [BannerEventTargets::SPLASH]);
        [$carousel, $splash] = $this->pages();

        $this->assertStringNotContainsString('name="event_type"', $carousel, 'the carousel has no kind, so no event choice');
        $this->assertStringContainsString('value="qa_only_splash"', $splash);
        $this->assertStringNotContainsString('value="event"', $carousel);
    }

    public function test_a_kind_whose_owner_is_switched_off_is_offered_nowhere_and_has_no_link(): void
    {
        $owner = (string) DB::table('app_features')->where('slug', '<>', 'banners_splash')->orderBy('id')->value('slug');
        if ($owner === '') {
            $this->markTestSkipped('no other feature on this server to switch');
        }
        BannerEventTargets::announce('qa_owned', $owner, 'qa owned label', [BannerEventTargets::CAROUSEL, BannerEventTargets::SPLASH], BannerEventTargets::OWN_URL);
        $banner = (object) ['url' => 'https://example.test/typed'];
        $was = DB::table('app_features')->where('slug', $owner)->value('status');
        try {
            DB::table('app_features')->where('slug', $owner)->update(['status' => 1]);
            \App\Services\AppFeatureService::forgetStatus($owner);
            $this->assertSame(['qa_owned'], array_keys(BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL)), 'control: with its owner on it is offered');
            $this->assertSame('https://example.test/typed', BannerEventTargets::urlFor('qa_owned', $banner));

            DB::table('app_features')->where('slug', $owner)->update(['status' => 0]);
            \App\Services\AppFeatureService::forgetStatus($owner);
            $this->assertSame([], BannerEventTargets::labelKeys(BannerEventTargets::CAROUSEL));
            $this->assertSame([], BannerEventTargets::labelKeys(BannerEventTargets::SPLASH));
            $this->assertSame('', BannerEventTargets::urlFor('qa_owned', $banner));
        } finally {
            DB::table('app_features')->where('slug', $owner)->update(['status' => $was]);
            \App\Services\AppFeatureService::forgetStatus($owner);
        }
    }
}
