<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\BannerCountry;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Support\Placements;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\TestCase;

/**
 * Open the edit page of a banner, post back what the page holds after changing only the sort: the placements and the countries stay.
 * Deselecting country takes its rows with it.
 */
final class BannerEditKeepsItsPlacementsTest extends TestCase
{
    use DatabaseTransactions;
    use OpensTheHomeTabs;
    use ProvisionsAdminRbac;

    private array $calls;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $kept = array_diff_key($this->calls, array_flip(['countries.enabled', 'countries.names']));
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $kept);
        FeatureCalls::register('countries.enabled', 'qa', fn () => [910001 => ['name' => 'QA One', 'flag' => ''], 910002 => ['name' => 'QA Two', 'flag' => '']]);
        FeatureCalls::register('countries.names', 'qa', fn (array $ids) => array_intersect_key([910001 => ['name' => 'QA One', 'flag' => ''], 910002 => ['name' => 'QA Two', 'flag' => '']], array_flip(array_map('intval', $ids))));
        Cache::put('host_agency', 1);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    private function editor(): Admin
    {
        $role = $this->adminRoleId('qaedit-' . uniqid(), ['name' => 'QA edit role']);
        foreach (['browse-banner', 'create-banner', 'edit-banner'] as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qaedit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA edit', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        return Admin::findOrFail($id);
    }

    private function banner(array $placements, array $countries): HomeCarousel
    {
        $banner = HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 3, 'sort' => 1]);
        foreach ($placements as $type) {
            HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $type, 'duration' => 3, 'duration_unit' => 'days', 'status' => 1]);
        }
        $banner->setCountries($countries);

        return $banner;
    }

    /** @return list<string> the values the page marks selected in the select with this name */
    private function selected(string $html, string $name): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($document);
        $out = [];
        foreach ($xpath->query('//select[@name="' . $name . '"]/option[@selected]') as $option) {
            $out[] = $option->getAttribute('value');
        }
        sort($out);

        return $out;
    }

    public function test_the_edit_page_preselects_the_placements_and_countries_and_posting_it_back_keeps_them(): void
    {
        $this->editor();
        $banner = $this->banner(['qa_strip_a', 'qa_strip_b', 'in_room'], [910001, 910002]);

        $html = $this->get('/admin/home_carousels/' . $banner->id . '/edit')->assertOk()->getContent();

        $this->assertSame(['qa_strip_a', 'qa_strip_b'], $this->selected($html, 'display_at[]'), 'a retired placement is not offered any more');
        $this->assertSame(['910001', '910002'], $this->selected($html, 'country_ids[]'));

        $response = $this->call('PUT', '/admin/home_carousels/' . $banner->id, [
            'form' => 2, 'input' => 3, 'enable' => 'on', 'type' => 'normal', 'sort' => 9,
            'display_at' => array_merge([''], $this->selected($html, 'display_at[]')),
            'country_ids' => array_merge([''], $this->selected($html, 'country_ids[]')),
        ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $fresh = HomeCarousel::with('displays', 'countryRows')->findOrFail($banner->id);
        $this->assertSame(9, (int) $fresh->sort);
        $this->assertEqualsCanonicalizing(['qa_strip_a', 'qa_strip_b', 'in_room'], $fresh->displays->pluck('display_type')->all(), 'saving without a change keeps every placement, also the one this server does not offer');
        $this->assertEqualsCanonicalizing([910001, 910002], $fresh->country_ids);
    }

    public function test_choosing_no_country_shows_the_banner_to_every_country_and_a_chosen_one_is_kept_whatever_the_places(): void
    {
        $this->editor();
        $banner = $this->banner(['qa_strip_a'], [910001]);
        $put = fn (array $countries) => $this->call('PUT', '/admin/home_carousels/' . $banner->id, [
            'form' => 2, 'input' => 3, 'enable' => 'on', 'type' => 'normal', 'sort' => 1,
            'display_at' => ['', 'qa_strip_b'], 'country_ids' => $countries,
        ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);

        $this->assertLessThan(400, $put(['', '910001'])->getStatusCode());
        $this->assertSame(['qa_strip_b'], HomeCarouselDisplay::where('home_carousel_id', $banner->id)->pluck('display_type')->all());
        $this->assertSame([910001], BannerCountry::where('home_carousel_id', $banner->id)->pluck('country_id')->map(fn ($id) => (int) $id)->all(), 'the country stays with a place that is not the country one');

        $this->assertLessThan(400, $put([''])->getStatusCode());
        $this->assertSame(0, BannerCountry::where('home_carousel_id', $banner->id)->count(), 'no country chosen: the banner is for every country');
    }

    public function test_an_admin_edit_of_the_time_takes_the_booking_mark_off_the_row(): void
    {
        $this->editor();
        $banner = $this->banner(['qa_strip_a', 'qa_strip_b'], []);
        DB::table('home_carousel_displays')->where('home_carousel_id', $banner->id)->update(['booked_country_id' => 910001]);

        $response = $this->save($banner, ['form' => 2, 'input' => 3, 'display_at' => ['', 'qa_strip_a', 'qa_strip_b']]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame([null, null], HomeCarouselDisplay::where('home_carousel_id', $banner->id)->orderBy('id')->pluck('booked_country_id')->all(), 'the rows are the admin\'s now');
    }

    public function test_a_link_banner_refuses_a_page_that_is_not_http_or_https(): void
    {
        $this->editor();
        $banner = $this->banner(['qa_strip_a'], []);

        foreach (['javascript:alert(1)', 'ftp://example.test/x', 'intent://x#Intent;end'] as $bad) {
            $response = $this->call('PUT', '/admin/home_carousels/' . $banner->id, [
                'form' => 2, 'input' => 3, 'enable' => 'on', 'type' => 'link', 'url' => $bad, 'sort' => 1, 'display_at' => ['', 'qa_strip_a'],
            ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);

            $this->assertContains($response->getStatusCode(), [302, 422], $bad);
            $this->assertNotSame($bad, HomeCarousel::findOrFail($banner->id)->url, $bad);
        }
    }

    public function test_choosing_other_countries_replaces_the_old_rows(): void
    {
        $banner = $this->banner(['qa_strip_a'], [910001, 910002]);

        $banner->setCountries([910002]);

        $this->assertSame([910002], BannerCountry::where('home_carousel_id', $banner->id)->pluck('country_id')->map(fn ($id) => (int) $id)->all());
    }

    /** a placement a country paid $hours for: an approved request and the display it put on show (a past $hours puts the end behind us) */
    private function paidPlacement(HomeCarousel $banner, string $type, int $hours, int $adminId): HomeCarouselDisplay
    {
        DB::table('superadmin_banner_requests')->insert([
            'user_id' => $adminId, 'home_carousel_id' => $banner->id, 'coins_deducted' => 50, 'status' => 'approved', 'notes' => 'display_' . $type, 'hours' => abs($hours),
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $banner->displays()->where('display_type', $type)->delete();

        return HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $type, 'duration' => abs($hours), 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()->subHours($hours < 0 ? 10 : 0)]);
    }

    private function save(HomeCarousel $banner, array $fields)
    {
        return $this->call('PUT', '/admin/home_carousels/' . $banner->id, $fields + ['enable' => 'on', 'type' => 'normal', 'sort' => 1], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
    }

    public function test_an_edit_with_a_shorter_duration_leaves_a_running_paid_placement_as_it_was_and_sets_the_free_one(): void
    {
        $admin = $this->editor();
        $banner = $this->banner(['qa_strip_a'], []);
        $paid = $this->paidPlacement($banner, 'qa_strip_a', 5, $admin->id);
        $endBefore = Carbon::parse($paid->fresh()->end_at);

        $response = $this->save($banner, ['form' => 1, 'input' => 1, 'display_at' => ['', 'qa_strip_b', 'qa_strip_a']]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $live = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->firstOrFail();
        $this->assertSame(5, (int) $live->duration, 'the paid hours stay');
        $this->assertTrue(Carbon::parse($live->end_at)->equalTo($endBefore), 'the paid end is not cut to one hour');
        $free = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_b')->firstOrFail();
        $this->assertSame(1, (int) $free->duration, 'the free placement takes the admin duration as before');
    }

    public function test_lengthening_a_paid_placement_from_the_panel_takes_the_booking_mark_off_it(): void
    {
        $admin = $this->editor();
        $banner = $this->banner([], []);
        $paid = $this->paidPlacement($banner, 'qa_strip_a', 5, $admin->id);
        DB::table('home_carousel_displays')->where('id', $paid->id)->update(['booked_country_id' => 910001]);

        $response = $this->save($banner, ['form' => 1, 'input' => 50, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $row = $paid->fresh();
        $this->assertGreaterThan(5, (int) $row->duration, 'the paid placement was lengthened');
        $this->assertNull($row->booked_country_id, 'and it is the admin\'s row now');
    }

    public function test_a_longer_duration_lengthens_a_running_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner([], []);
        $paid = $this->paidPlacement($banner, 'qa_strip_a', 5, $admin->id);
        $endBefore = Carbon::parse($paid->fresh()->end_at);

        $response = $this->save($banner, ['form' => 2, 'input' => 3, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $live = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->firstOrFail();
        $this->assertTrue(Carbon::parse($live->end_at)->greaterThan($endBefore->copy()->addDays(2)), 'three days from its start is later than the five paid hours');
        $this->assertSame('days', $live->duration_unit);
    }

    public function test_taking_a_running_paid_placement_off_is_refused_with_a_message_and_nothing_is_saved(): void
    {
        $admin = $this->editor();
        $banner = $this->banner(['qa_strip_b'], []);
        $paid = $this->paidPlacement($banner, 'qa_strip_a', 5, $admin->id);

        $response = $this->save($banner, ['form' => 2, 'input' => 3, 'sort' => 77, 'display_at' => ['', 'qa_strip_b']]);

        $this->assertContains($response->getStatusCode(), [302, 422]);
        $this->assertStringContainsString(__('QA strip A'), implode(' ', session('errors')->get('display_at')), 'the message names the placement');
        $this->assertSame(1, (int) HomeCarousel::findOrFail($banner->id)->sort, 'the refused edit saved nothing');
        $this->assertEqualsCanonicalizing(['qa_strip_b', 'qa_strip_a'], HomeCarouselDisplay::where('home_carousel_id', $banner->id)->pluck('display_type')->all());
        $this->assertSame(5, (int) $paid->fresh()->duration);
    }

    public function test_an_ended_paid_placement_can_be_taken_off_and_a_banner_with_no_paid_one_is_set_by_the_edit(): void
    {
        $admin = $this->editor();
        $ended = $this->banner([], []);
        $this->paidPlacement($ended, 'qa_strip_a', -2, $admin->id);

        $this->assertLessThan(400, $this->save($ended, ['form' => 2, 'input' => 3, 'display_at' => ['', 'qa_strip_a']])->getStatusCode());
        $this->assertSame(['qa_strip_a'], HomeCarouselDisplay::where('home_carousel_id', $ended->id)->pluck('display_type')->all(), 'an ended paid placement is no longer protected');

        $plain = $this->banner(['qa_strip_a'], []);
        $this->assertLessThan(400, $this->save($plain, ['form' => 1, 'input' => 1, 'display_at' => ['', 'qa_strip_a']])->getStatusCode());
        $this->assertSame(1, (int) HomeCarouselDisplay::where('home_carousel_id', $plain->id)->value('duration'));
    }

    private function toggle(HomeCarousel $banner, string $type, int $status)
    {
        return $this->call('POST', '/admin/home-carousel-display-toggle', ['home_carousel_id' => $banner->id, 'display_type' => $type, 'status' => $status], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
    }

    public function test_the_grid_switch_will_not_turn_off_a_running_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner(['qa_strip_a'], []);
        $paid = $this->paidPlacement($banner, 'qa_strip_a', 5, $admin->id);

        $response = $this->toggle($banner, 'qa_strip_a', 0);

        $response->assertStatus(422)->assertJsonPath('success', false);
        $this->assertStringContainsString(__('QA strip A'), (string) $response->json('message'), 'the message names the placement');
        $this->assertSame(1, (int) $paid->fresh()->status, 'the paid placement is still on');
        $this->assertSame(1, (int) $this->toggle($banner, 'qa_strip_a', 1)->assertOk()->json('success'), 'switching it on is not refused');
    }

    public function test_the_grid_switch_still_turns_off_a_free_placement_and_an_ended_paid_one(): void
    {
        $admin = $this->editor();
        $banner = $this->banner(['qa_strip_a'], []);
        $ended = $this->paidPlacement($banner, 'qa_strip_a', -2, $admin->id);

        $this->toggle($banner, 'qa_strip_a', 0)->assertOk();
        $this->toggle($banner, 'qa_strip_a', 0)->assertOk();

        $this->assertSame(0, (int) HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->value('status'));
        $this->assertSame(0, (int) $ended->fresh()->status);
    }

    public function test_a_save_that_names_no_placement_changes_none(): void
    {
        $this->editor();
        $banner = $this->banner(['qa_strip_a'], []);

        $this->call('PUT', '/admin/home_carousels/' . $banner->id, ['form' => 2, 'input' => 3, 'enable' => 'on', 'type' => 'normal', 'sort' => 4], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'])->assertRedirect();

        $this->assertSame(['qa_strip_a'], HomeCarouselDisplay::where('home_carousel_id', $banner->id)->pluck('display_type')->all());
    }
}
