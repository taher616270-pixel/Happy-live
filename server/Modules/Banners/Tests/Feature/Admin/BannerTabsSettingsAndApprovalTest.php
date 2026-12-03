<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Models\Setting;
use App\Support\FeatureCalls;
use App\Support\StripPlaces;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Contracts\BannerMarketplace;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Services\BannerRequestDecisions;
use Modules\Banners\Support\CountryBannerMode;
use Modules\Banners\Support\Placements;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The tabs' placements follow the feature that draws the tab, the requests row follows the countries, the settings page has no price and
 * carries the switch of the country manager's banner (automatic / needs approval), and that switch decides whether the banner goes on show.
 */
final class BannerTabsSettingsAndApprovalTest extends TestCase
{
    use DatabaseTransactions;
    use OpensTheHomeTabs;
    use ProvisionsAdminRbac;

    private array $calls;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->openTheHomeTabs();
        Cache::flush();
        Cache::put('host_agency', 1);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        $this->restoreTheHomeTabs();
        Cache::flush();
        parent::tearDown();
    }

    private function countries(bool $answering): void
    {
        $kept = array_diff_key($this->calls, array_flip(['countries.enabled', 'countries.names']));
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $kept);
        if ($answering) {
            FeatureCalls::register('countries.enabled', 'qa', fn () => [910001 => ['name' => 'QA One', 'flag' => '']]);
        }
    }

    private function admin(array $slugs): Admin
    {
        $role = $this->adminRoleId('qatabs-' . uniqid(), ['name' => 'QA tabs role']);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qatabs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA tabs', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        return Admin::findOrFail($id);
    }

    public function test_a_place_is_offered_only_while_a_feature_announces_it(): void
    {
        StripPlaces::flush();
        $this->assertSame([], Placements::ids(), 'a base alone has no list page to put a banner in');
        $this->assertSame([], Placements::labels());

        StripPlaces::announce('qa_strip_b', 'qa', 'QA strip B');
        StripPlaces::announce('qa_strip_a', 'qa', 'QA strip A', country: true);
        $this->assertSame(['qa_strip_b', 'qa_strip_a'], Placements::ids());
        $this->assertSame(['qa_strip_b' => 'QA strip B', 'qa_strip_a' => 'QA strip A'], Placements::labels());
        $this->assertSame('qa_strip_a', StripPlaces::countryPlace());

        StripPlaces::flush();
        StripPlaces::announce('qa_strip_b', 'qa', 'QA strip B');
        $this->assertNull(StripPlaces::countryPlace(), 'no place says it is the country one');
    }

    public function test_a_country_manager_banner_with_no_country_place_is_kept_for_the_country_and_shown_nowhere(): void
    {
        $this->admin([]);
        StripPlaces::flush();
        $banner = $this->managerBanner();

        app(BannerMarketplace::class)->showInCountry($banner, 910001, 3, 2);

        $this->assertSame([910001], $banner->fresh()->country_ids);
        $this->assertSame(0, $banner->displays()->count());
        $this->assertSame(0, BannerRequest::where('home_carousel_id', $banner->id)->count());
    }

    public function test_the_requests_row_is_drawn_only_where_the_countries_answer(): void
    {
        $gate = PanelSlots::get('menu.row_gate', 'country-banner-requests');
        $this->assertNotNull($gate, 'the banners register the gate of their requests row');

        $this->countries(false);
        $this->assertFalse($gate['visible']());
        $this->countries(true);
        $this->assertTrue($gate['visible']());
    }

    public function test_the_settings_page_has_no_price_and_carries_the_switch(): void
    {
        $this->countries(true);
        $this->admin(['browse-banner-setting']);

        $html = $this->get('/admin/home-carousel-settings')->assertOk()->getContent();

        $this->assertStringNotContainsString('Price for', $html);
        foreach (['qa_strip_a', 'qa_strip_b', 'qa_strip_c'] as $price) {
            $this->assertStringNotContainsString('name="' . $price . '"', $html, $price);
        }
        $this->assertStringContainsString('name="banner_country_approval"', $html);
        $this->assertMatchesRegularExpression('/<option value="auto"\s+selected/', $html, 'automatic is the default');

        Setting::updateOrCreate(['key' => CountryBannerMode::KEY], ['value' => 'approve']);
        $html = $this->get('/admin/home-carousel-settings')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="approve"\s+selected/', $html);

        $this->countries(false);
        $this->assertStringNotContainsString('banner_country_approval', $this->get('/admin/home-carousel-settings')->assertOk()->getContent(), 'with no countries there is nothing to approve');
    }

    public function test_anything_but_approve_reads_as_automatic(): void
    {
        $this->assertSame('auto', CountryBannerMode::mode());
        Setting::updateOrCreate(['key' => CountryBannerMode::KEY], ['value' => 'garbage']);
        $this->assertSame('auto', CountryBannerMode::mode());
        Setting::updateOrCreate(['key' => CountryBannerMode::KEY], ['value' => 'approve']);
        $this->assertSame('approve', CountryBannerMode::mode());
    }

    private function managerBanner(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
    }

    public function test_automatic_puts_the_banner_on_show_in_his_country_at_once(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();

        app(BannerMarketplace::class)->showInCountry($banner, 910001, 3, 2);

        $this->assertTrue($banner->displays()->where('display_type', 'qa_strip_a')->exists());
        $this->assertSame([910001], $banner->fresh()->country_ids);
        $this->assertSame(0, BannerRequest::where('home_carousel_id', $banner->id)->count());
    }

    public function test_needs_approval_keeps_it_off_show_until_an_admin_approves_and_asks_only_once(): void
    {
        $manager = $this->admin([]);
        Setting::updateOrCreate(['key' => CountryBannerMode::KEY], ['value' => 'approve']);
        $banner = $this->managerBanner();
        $market = app(BannerMarketplace::class);

        $market->showInCountry($banner, 910001, 3, 2);
        $market->showInCountry($banner, 910001, 3, 2);

        $this->assertFalse($banner->displays()->where('display_type', 'qa_strip_a')->exists(), 'nothing is on show before the approval');
        $this->assertSame([910001], $banner->fresh()->country_ids, 'the banner stays his, so his grid still lists it');
        $requests = BannerRequest::where('home_carousel_id', $banner->id)->get();
        $this->assertCount(1, $requests, 'saving again does not file a second request');
        $request = $requests->first();
        $this->assertSame(['pending', 'display_qa_strip_a', 72, 0, null, null, (int) $manager->id], [$request->status, $request->notes, (int) $request->hours, (int) $request->coins_deducted, $request->payer_type, $request->payer_id, (int) $request->user_id]);

        app(BannerRequestDecisions::class)->approve((int) $request->id, (int) $manager->id, 'QA');

        $display = $banner->displays()->where('display_type', 'qa_strip_a')->first();
        $this->assertNotNull($display, 'the approval puts it on show');
        $this->assertSame(1, (int) $display->status);
        $this->assertTrue(\Carbon\Carbon::parse($display->end_at)->isFuture());
    }

    public function test_a_rejected_request_leaves_nothing_on_show_and_owes_nothing(): void
    {
        $manager = $this->admin([]);
        Setting::updateOrCreate(['key' => CountryBannerMode::KEY], ['value' => 'approve']);
        $banner = $this->managerBanner();
        app(BannerMarketplace::class)->showInCountry($banner, 910001, 1, 1);
        $request = BannerRequest::where('home_carousel_id', $banner->id)->firstOrFail();

        app(BannerRequestDecisions::class)->reject((int) $request->id, (int) $manager->id, 'QA');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertFalse($banner->displays()->where('display_type', 'qa_strip_a')->exists());
    }

    private function paidRequest(HomeCarousel $banner, int $manager, string $notes): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $manager, 'home_carousel_id' => $banner->id, 'coins_deducted' => 50, 'status' => 'pending', 'notes' => $notes, 'hours' => 3,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_paid_request_for_a_place_nobody_announces_is_rejected_not_approved(): void
    {
        $manager = $this->admin([]);
        $told = [];
        \Illuminate\Support\Facades\Event::listen(\Modules\Banners\Events\BannerRequestRejected::class, function ($event) use (&$told) {
            $told[] = [$event->requestId, $event->coinsPaid];
        });

        foreach (['qa_strip_c', 'discover'] as $place) {
            $banner = $this->managerBanner();
            $id = $this->paidRequest($banner, (int) $manager->id, 'display_' . $place);

            try {
                app(BannerRequestDecisions::class)->approve($id, (int) $manager->id, 'QA');
                $this->fail("a request for '{$place}' was approved");
            } catch (\Modules\Banners\Services\BannerPlacementNotApplied) {
            }

            $this->assertSame('rejected', BannerRequest::findOrFail($id)->status, $place);
            $this->assertSame(0, $banner->displays()->count(), "nothing is put on show for '{$place}'");
            $this->assertContains([$id, 50], $told, "the rejection of '{$place}' is told once, with what was paid, and nothing is given back");
        }
    }

    public function test_a_paid_request_for_an_announced_place_is_still_approved(): void
    {
        $manager = $this->admin([]);
        $banner = $this->managerBanner();
        $id = $this->paidRequest($banner, (int) $manager->id, 'display_qa_strip_b');

        app(BannerRequestDecisions::class)->approve($id, (int) $manager->id, 'QA');

        $this->assertSame('approved', BannerRequest::findOrFail($id)->status);
        $this->assertTrue($banner->displays()->where('display_type', 'qa_strip_b')->exists());
    }

    public function test_showing_a_country_banner_never_shortens_or_rewrites_a_row_that_was_there(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $forever = $banner->displays()->create(['display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);

        app(BannerMarketplace::class)->showInCountry($banner, 910001, 3, 2);

        $row = $forever->fresh();
        $this->assertSame(['lifetime', 0, null], [$row->duration_unit, (int) $row->duration, $row->end_at], 'the admin row with no end is left as it is');
        $this->assertSame([910001], $banner->fresh()->country_ids, 'the country still gets the banner');

        $longer = $this->managerBanner();
        $end = now()->addDays(30)->startOfSecond();
        $kept = $longer->displays()->create(['display_type' => 'qa_strip_a', 'duration' => 30, 'duration_unit' => 'days', 'status' => 1, 'end_at' => $end]);
        app(BannerMarketplace::class)->showInCountry($longer, 910001, 2, 2);
        $this->assertTrue(\Carbon\Carbon::parse($kept->fresh()->end_at)->equalTo($end), 'a longer row is not cut to the days asked');

        $shorter = $this->managerBanner();
        $short = $shorter->displays()->create(['display_type' => 'qa_strip_a', 'duration' => 1, 'duration_unit' => 'days', 'status' => 1, 'end_at' => now()->addDay()]);
        app(BannerMarketplace::class)->showInCountry($shorter, 910001, 5, 2);
        $this->assertTrue(\Carbon\Carbon::parse($short->fresh()->end_at)->equalTo(\Carbon\Carbon::parse($short->end_at)), 'a row that is not the booking\'s is not written at all, not even lengthened');
        $this->assertNull($short->fresh()->booked_country_id, 'and not marked as the booking\'s');
    }

    public function test_a_country_manager_cannot_mark_an_admin_row_with_one_booking_and_shorten_it_with_the_next(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $end = now()->addHours(2)->startOfSecond();
        $admin = $banner->displays()->create(['display_type' => 'qa_strip_a', 'duration' => 2, 'duration_unit' => 'hours', 'status' => 1, 'end_at' => $end]);
        $market = app(BannerMarketplace::class);

        $market->showInCountry($banner, 910001, 30, 2);
        $market->showInCountry($banner->fresh(), 910001, 1, 1);

        $row = $admin->fresh();
        $this->assertTrue(\Carbon\Carbon::parse($row->end_at)->equalTo($end), 'the admin row keeps its end through both bookings');
        $this->assertNull($row->booked_country_id);
    }

    public function test_a_country_cannot_shorten_the_row_that_another_country_booked_on_the_same_banner(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $market = app(BannerMarketplace::class);
        $market->showInCountry($banner, 910001, 30, 2);
        $row = $banner->displays()->firstOrFail();
        $this->assertSame(910001, (int) $row->booked_country_id);
        $end = \Carbon\Carbon::parse($row->end_at);

        $market->showInCountry($banner->fresh(), 910002, 1, 1);

        $this->assertTrue(\Carbon\Carbon::parse($row->fresh()->end_at)->equalTo($end), 'the second country did not shorten the first country\'s booking');
        $this->assertEqualsCanonicalizing([910001, 910002], $banner->fresh()->country_ids, 'but it has the banner too');
    }

    public function test_a_country_changes_its_own_booking_after_another_country_was_added_and_the_other_cannot_touch_it(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $market = app(BannerMarketplace::class);
        $market->showInCountry($banner, 910001, 30, 2);
        $market->showInCountry($banner->fresh(), 910002, 1, 1);
        $row = $banner->displays()->firstOrFail();
        $this->assertSame(910001, (int) $row->booked_country_id, 'the row stays the first country\'s');
        $this->assertTrue(\Carbon\Carbon::parse($row->end_at)->greaterThan(now()->addDays(29)), 'the second country did not shorten it');

        $market->showInCountry($banner->fresh(), 910001, 1, 1);

        $this->assertTrue(\Carbon\Carbon::parse($banner->displays()->firstOrFail()->end_at)->lessThan(now()->addDay()), 'the first country still rewrites its own booking, although the banner has another country now');
        $this->assertSame(910001, (int) $banner->displays()->firstOrFail()->booked_country_id);
    }

    public function test_a_row_nobody_booked_is_not_written_by_any_country_even_one_that_carried_the_old_mark(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $end = now()->addDays(10)->startOfSecond();
        $row = $banner->displays()->create(['display_type' => 'qa_strip_a', 'duration' => 10, 'duration_unit' => 'days', 'status' => 1, 'end_at' => $end]);
        $this->assertNull($row->fresh()->booked_country_id);

        app(BannerMarketplace::class)->showInCountry($banner, 910001, 1, 1);

        $this->assertTrue(\Carbon\Carbon::parse($row->fresh()->end_at)->equalTo($end));
        $this->assertNull($row->fresh()->booked_country_id, 'and it is not given a country');
    }

    public function test_a_row_the_booking_made_and_the_admin_then_made_permanent_is_not_given_an_end(): void
    {
        $this->admin([]);
        $banner = $this->managerBanner();
        $market = app(BannerMarketplace::class);
        $market->showInCountry($banner, 910001, 1, 1);
        $row = $banner->displays()->firstOrFail();
        $this->assertSame(910001, (int) $row->booked_country_id, 'the booking records its country on the row it creates');
        DB::table('home_carousel_displays')->where('id', $row->id)->update(['end_at' => null, 'duration_unit' => 'lifetime']);

        $market->showInCountry($banner->fresh(), 910001, 1, 1);

        $this->assertNull(DB::table('home_carousel_displays')->where('id', $row->id)->value('end_at'));
    }
}
