<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Admin;

use App\Models\Admin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Admin\Controllers\HomeCarouselController;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Banners\Tests\OpensTheHomeTabs;
use Tests\TestCase;

/**
 * One rule: a placement a country paid for and that is still running is never shortened, switched off, hidden or deleted, from any door
 * (the form, the grid switch, the display switch, the delete, a script that saves the model). Lengthening it is the only change.
 * Adam's attacks of 2026-11-03 (S1..S9), kept as tests; each asserts the END of the placement, not only that the call went through.
 */
final class BannerPaidPlacementIsNeverCutTest extends TestCase
{
    use DatabaseTransactions;
    use OpensTheHomeTabs;
    use ProvisionsAdminRbac;

    private const HDR = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'];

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
    }

    private function editor(): Admin
    {
        $role = $this->adminRoleId('paidcut-' . uniqid(), ['name' => 'paid cut']);
        foreach (['browse-banner', 'create-banner', 'edit-banner', 'delete-banner'] as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'paidcut-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'paid cut', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        return Admin::findOrFail($id);
    }

    /** a banner of three days (form 2, input 3) */
    private function banner(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 3, 'sort' => 1]);
    }

    private function requestRow(HomeCarousel $banner, string $type, string $status, int $hours, int $adminId, ?Carbon $decidedAt = null): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $adminId, 'home_carousel_id' => $banner->id, 'coins_deducted' => 50, 'status' => $status, 'notes' => 'display_' . $type, 'hours' => $hours,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001, 'decided_at' => $decidedAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a placement a country paid $hours for and that was put on show now (an approved request and its display) */
    private function paid(HomeCarousel $banner, string $type, int $hours, int $adminId): HomeCarouselDisplay
    {
        $this->requestRow($banner, $type, 'approved', $hours, $adminId, now());

        return HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $type, 'duration' => $hours, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
    }

    private function saveBanner(HomeCarousel $banner, array $fields)
    {
        return $this->call('PUT', '/admin/home_carousels/' . $banner->id, $fields + ['enable' => 'on', 'type' => 'normal', 'sort' => 1], [], [], self::HDR);
    }

    private function flip(HomeCarousel $banner, string $type, int $status)
    {
        return $this->call('POST', '/admin/home-carousel-display-toggle', ['home_carousel_id' => $banner->id, 'display_type' => $type, 'status' => $status], [], [], self::HDR);
    }

    /** @return list<string> */
    private function types(HomeCarousel $banner): array
    {
        $types = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->pluck('display_type')->all();
        sort($types);

        return $types;
    }

    private function end(HomeCarouselDisplay $display): ?Carbon
    {
        $at = $display->fresh()->end_at;

        return $at ? Carbon::parse($at) : null;
    }

    // B1: the display switch ON does not touch the time that was paid for

    public function test_switching_a_paid_placement_on_keeps_its_end_even_when_it_is_longer_than_the_banner_duration(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 200, $admin->id);
        $before = $this->end($display);

        $this->flip($banner, 'qa_strip_a', 1)->assertOk();

        $after = $display->fresh();
        $this->assertTrue($before->equalTo($this->end($display)), 'the end the country paid for is what it was (' . $before . ' -> ' . $after->end_at . ')');
        $this->assertSame(200, (int) $after->duration);
        $this->assertSame('hours', $after->duration_unit);
    }

    public function test_switching_on_a_paid_placement_that_was_off_switches_it_on_and_leaves_its_time(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 200, $admin->id);
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['status' => 0]);
        $before = $this->end($display);

        $this->flip($banner, 'qa_strip_a', 1)->assertOk();

        $this->assertSame(1, (int) $display->fresh()->status, 'the switch does its one job');
        $this->assertTrue($before->equalTo($this->end($display)));
        $this->assertSame(200, (int) $display->fresh()->duration);
    }

    public function test_a_longer_banner_duration_never_gives_a_no_end_paid_placement_an_end(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['end_at' => null, 'duration' => 0, 'duration_unit' => 'lifetime']);

        $this->saveBanner($banner, ['form' => 2, 'input' => 3, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertNull($display->fresh()->end_at, 'a placement with no end is not given one by an edit');
    }

    public function test_switching_off_a_paid_placement_is_refused_and_a_free_one_still_follows_the_banner_duration(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $this->flip($banner, 'qa_strip_a', 0)->assertStatus(422);
        $this->assertSame(1, (int) $display->fresh()->status);

        $free = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_b', 'duration' => 1, 'duration_unit' => 'hours', 'status' => 0, 'created_at' => now()]);
        $this->flip($banner, 'qa_strip_b', 1)->assertOk();
        $this->assertSame(1, (int) $free->fresh()->status);
        $this->assertSame('days', $free->fresh()->duration_unit, 'a free placement takes the banner duration as before');
    }

    // B3: the approval switches the placement on

    public function test_an_approval_over_an_ended_placement_the_admin_had_switched_off_puts_it_on_show(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $old = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 1, 'duration_unit' => 'hours', 'created_at' => now()->subDays(2)]);
        $old->forceFill(['status' => 0])->saveQuietly();
        $id = $this->requestRow($banner, 'qa_strip_a', 'pending', 4, $admin->id);

        app(BannerRequestDecisions::class)->approve($id, $admin->id, 'qa');

        $live = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->firstOrFail();
        $this->assertSame(1, (int) $live->status, 'paid and approved: it shows');
        $this->assertTrue(Carbon::parse($live->end_at)->isFuture());
        $this->assertSame([1], HomeCarousel::query()->whereKey($banner->id)->pluck('enable')->map(fn ($v) => (int) $v)->all());
    }

    public function test_an_approval_with_no_placement_yet_creates_it_switched_on_and_a_later_switch_on_does_not_cut_it(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $id = $this->requestRow($banner, 'qa_strip_b', 'pending', 200, $admin->id);

        app(BannerRequestDecisions::class)->approve($id, $admin->id, 'qa');

        $display = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_b')->firstOrFail();
        $this->assertSame(1, (int) $display->status);
        $end = $this->end($display);
        $this->flip($banner, 'qa_strip_b', 1)->assertOk();
        $this->assertTrue($end->equalTo($this->end($display)));
    }

    // B2: no end (NULL) is not a way past the guard

    public function test_an_edit_cannot_turn_a_running_paid_placement_into_a_lifetime_one(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        $before = $this->end($display);

        $response = $this->saveBanner($banner, ['form' => 4, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertContains($response->getStatusCode(), [302, 422]);
        $this->assertStringContainsString(__('QA strip A'), implode(' ', session('errors')->get('form')));
        $this->assertTrue($before->equalTo($this->end($display)), 'the placement still ends when it was paid to end');
        $this->assertSame(5, (int) $display->fresh()->duration);
    }

    public function test_lifetime_and_then_taking_it_off_cannot_remove_a_running_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $this->saveBanner($banner, ['form' => 4, 'display_at' => ['', 'qa_strip_a']]);
        $this->saveBanner($banner, ['form' => 1, 'input' => 1, 'display_at' => ['']]);

        $this->assertSame(['qa_strip_a'], $this->types($banner));
    }

    public function test_a_paid_placement_with_no_end_is_running_while_what_was_paid_for_has_not_passed_and_removable_after(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['end_at' => null, 'duration' => 0, 'duration_unit' => 'lifetime']);

        $this->assertSame(['qa_strip_a'], $banner->paidRunningPlacements());
        $this->saveBanner($banner, ['form' => 1, 'input' => 1, 'display_at' => ['']]);
        $this->assertSame(['qa_strip_a'], $this->types($banner), 'a no-end paid placement is not removed inside the paid hours');

        DB::table('superadmin_banner_requests')->where('home_carousel_id', $banner->id)->update(['decided_at' => now()->subHours(6)]);
        $this->assertSame([], $banner->fresh()->paidRunningPlacements());
        $this->saveBanner($banner, ['form' => 1, 'input' => 1, 'display_at' => ['']]);
        $this->assertSame([], $this->types($banner), 'after the paid hours it is an ordinary placement');
    }

    public function test_an_edit_that_re_saves_a_lifetime_banner_does_not_touch_the_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $banner->update(['form' => 4]);
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        $before = $this->end($display);

        $response = $this->saveBanner($banner->fresh(), ['form' => 4, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertLessThan(400, $response->getStatusCode(), (string) $response->getContent());
        $this->assertTrue($before->equalTo($this->end($display)));
        $this->assertSame('hours', $display->fresh()->duration_unit);
    }

    // B4: a banner that carries a running paid placement is not deleted

    public function test_deleting_a_banner_that_carries_a_running_paid_placement_is_refused(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

        $this->assertNotNull(HomeCarousel::find($banner->id), 'the banner is still there');
        $this->assertSame(['qa_strip_a'], $this->types($banner));
        $this->assertSame(1, BannerRequest::where('home_carousel_id', $banner->id)->count(), 'and so is the paid request');
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return \Illuminate\Support\Facades\Storage::disk(config('admin.upload.disk'));
    }

    /** a banner whose image is a real file on the upload disk */
    private function bannerWithImage(): array
    {
        $path = 'banners/paid-cut-' . uniqid() . '.webp';
        $this->disk()->put($path, 'image-bytes');

        return [HomeCarousel::create(['img' => $path, 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 3, 'sort' => 1]), $path];
    }

    // N1: the panel removes the image file before it deletes the row: a refused delete must not lose the image

    public function test_a_refused_delete_of_a_banner_with_a_running_paid_placement_keeps_its_image_file_and_says_so(): void
    {
        $admin = $this->editor();
        [$banner, $path] = $this->bannerWithImage();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        try {
            $response = $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

            $this->assertTrue($this->disk()->exists($path), 'the image of a banner that stays is still on the disk');
            $response->assertStatus(422)->assertJsonPath('status', false);
            $this->assertStringContainsString(__('QA strip A'), (string) $response->json('message'));
            $this->assertNotNull(HomeCarousel::find($banner->id));
        } finally {
            $this->disk()->delete($path);
        }
    }

    public function test_a_refused_delete_of_a_banner_with_a_paid_pending_request_keeps_its_image_file(): void
    {
        $admin = $this->editor();
        [$banner, $path] = $this->bannerWithImage();
        $this->requestRow($banner, 'qa_strip_a', 'pending', 5, $admin->id);

        try {
            $response = $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

            $this->assertTrue($this->disk()->exists($path));
            $response->assertStatus(422)->assertJsonPath('status', false);
            $this->assertSame(1, BannerRequest::where('home_carousel_id', $banner->id)->count());
        } finally {
            $this->disk()->delete($path);
        }
    }

    public function test_a_batch_delete_with_one_refused_banner_deletes_nothing_and_loses_no_image(): void
    {
        $admin = $this->editor();
        [$free, $freePath] = $this->bannerWithImage();
        [$kept, $keptPath] = $this->bannerWithImage();
        $this->paid($kept, 'qa_strip_a', 5, $admin->id);

        try {
            $response = $this->call('DELETE', '/admin/home_carousels/' . $free->id . ',' . $kept->id, [], [], [], self::HDR);

            $response->assertStatus(422)->assertJsonPath('status', false);
            $this->assertNotNull(HomeCarousel::find($free->id), 'the free banner of the batch stays too: the batch is refused whole');
            $this->assertNotNull(HomeCarousel::find($kept->id));
            $this->assertTrue($this->disk()->exists($freePath));
            $this->assertTrue($this->disk()->exists($keptPath));
        } finally {
            $this->disk()->delete([$freePath, $keptPath]);
        }
    }

    public function test_deleting_a_banner_nobody_paid_for_still_removes_the_banner_and_its_image(): void
    {
        $this->editor();
        [$banner, $path] = $this->bannerWithImage();

        try {
            $response = $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

            $response->assertOk()->assertJsonPath('status', true);
            $this->assertNull(HomeCarousel::find($banner->id));
            $this->assertFalse($this->disk()->exists($path), 'a delete that is allowed removes the file as before');
        } finally {
            $this->disk()->delete($path);
        }
    }

    public function test_the_marketplace_port_names_the_refusal_for_a_screen_that_is_not_the_banners_own(): void
    {
        $admin = $this->editor();
        $free = $this->banner();
        $kept = $this->banner();
        $this->paid($kept, 'qa_strip_a', 5, $admin->id);
        $port = app(\Modules\Banners\Contracts\BannerMarketplace::class);

        $this->assertNull($port->deletionRefusal((string) $free->id));
        $this->assertNotNull($port->deletionRefusal($free->id . ',' . $kept->id), 'one refused banner refuses the whole request');
        $this->assertNotNull($port->deletionRefusal((string) $kept->id));
    }

    public function test_a_banner_whose_paid_placement_has_ended_is_deleted_as_before(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        $display->forceFill(['created_at' => now()->subDays(2), 'end_at' => now()->subDay()])->saveQuietly();

        $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

        $this->assertNull(HomeCarousel::find($banner->id));
    }

    // B5: the banner stays enabled while a paid placement runs

    public function test_the_form_cannot_switch_off_a_banner_with_a_running_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $response = $this->saveBanner($banner, ['enable' => 'off', 'form' => 2, 'input' => 3, 'display_at' => ['', 'qa_strip_a']]);

        $this->assertContains($response->getStatusCode(), [302, 422]);
        $this->assertStringContainsString(__('QA strip A'), implode(' ', session('errors')->get('enable')));
        $this->assertSame(1, (int) $banner->fresh()->enable);
    }

    public function test_the_grid_switch_cannot_switch_off_a_banner_with_a_running_paid_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $response = $this->call('PUT', '/admin/home_carousels/' . $banner->id, ['enable' => 'off', '_method' => 'PUT'], [], [], self::HDR);

        $response->assertStatus(422)->assertJsonPath('status', false);
        $this->assertStringContainsString(__('QA strip A'), (string) $response->json('message'));
        $this->assertSame(1, (int) $banner->fresh()->enable);
    }

    public function test_a_banner_with_no_running_paid_placement_is_switched_off_by_the_form_and_the_grid_as_before(): void
    {
        $admin = $this->editor();
        $free = $this->banner();
        $ended = $this->banner();
        $display = $this->paid($ended, 'qa_strip_a', 5, $admin->id);
        $display->forceFill(['created_at' => now()->subDays(2), 'end_at' => now()->subDay()])->saveQuietly();
        $rejected = $this->banner();
        $this->requestRow($rejected, 'qa_strip_a', 'rejected', 5, $admin->id, now());

        $this->call('PUT', '/admin/home_carousels/' . $free->id, ['enable' => 'off', '_method' => 'PUT'], [], [], self::HDR);
        $this->saveBanner($ended, ['enable' => 'off', 'form' => 2, 'input' => 3]);
        $this->saveBanner($rejected, ['enable' => 'off', 'form' => 2, 'input' => 3]);

        $this->assertSame([0, 0, 0], [(int) $free->fresh()->enable, (int) $ended->fresh()->enable, (int) $rejected->fresh()->enable]);
    }

    // item 7: a script that saves the model is held by the same rule

    public function test_saving_the_models_directly_cannot_cut_a_running_paid_placement_or_its_banner(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        $before = $this->end($display);

        $this->assertFalse($banner->update(['enable' => 0]));
        $this->assertFalse($banner->delete());
        $this->assertFalse($display->update(['status' => 0]));
        $this->assertFalse($display->update(['duration' => 1, 'duration_unit' => 'hours']), 'a shorter paid time is refused');
        $this->assertFalse($display->update(['duration' => 0, 'duration_unit' => 'lifetime']), 'no end is refused');
        $this->assertFalse($display->delete());

        $display = $display->fresh();
        $this->assertTrue($display->update(['duration' => 9, 'duration_unit' => 'hours']), 'a longer time is the one change allowed');
        $this->assertTrue($this->end($display)->greaterThan($before));
        $this->assertSame(1, (int) $banner->fresh()->enable);
    }

    // T4: the rest of the layers, each held by a test of its own

    public function test_a_rejected_or_pending_request_does_not_protect_a_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->requestRow($banner, 'qa_strip_a', 'rejected', 5, $admin->id, now());
        $this->requestRow($banner, 'qa_strip_b', 'pending', 5, $admin->id);
        foreach (['qa_strip_a', 'qa_strip_b'] as $type) {
            HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $type, 'duration' => 5, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        }
        $this->assertSame([], $banner->paidRunningPlacements());

        $this->saveBanner($banner, ['form' => 1, 'input' => 1, 'display_at' => ['']]);

        $this->assertSame([], $this->types($banner), 'only an approved request protects a placement');
    }

    public function test_a_shorter_end_is_refused_on_a_clean_instance_of_the_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 200, $admin->id);
        $end = $this->end($display);

        // a clean instance: the refusal must come from the end being shorter, not from an earlier refused attempt that left the object dirty
        $clean = HomeCarouselDisplay::findOrFail($display->id);
        $this->assertFalse($clean->update(['duration' => 1, 'duration_unit' => 'hours']));

        $this->assertTrue($end->equalTo($this->end($display)));
    }

    public function test_a_longer_end_is_allowed_on_a_clean_instance_of_the_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 200, $admin->id);
        $end = $this->end($display);

        $this->assertTrue(HomeCarouselDisplay::findOrFail($display->id)->update(['duration' => 300, 'duration_unit' => 'hours']));

        $this->assertTrue($this->end($display)->greaterThan($end));
    }

    public function test_the_paid_window_is_the_latest_of_the_approved_requests_of_the_placement(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        DB::table('superadmin_banner_requests')->where('home_carousel_id', $banner->id)->update(['decided_at' => now()->subHours(20)->format('Y-m-d H:i:s.u')]);
        $this->requestRow($banner, 'qa_strip_a', 'approved', 100, $admin->id, now());
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['end_at' => null, 'duration' => 0, 'duration_unit' => 'lifetime']);

        $this->assertSame(['qa_strip_a'], $banner->paidRunningPlacements(), 'the older request is over, the newer one is not: the placement has no end and is still inside the later paid window');
    }

    public function test_the_form_refuses_taking_off_a_paid_placement_and_says_which_field(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);

        $this->saveBanner($banner, ['form' => 2, 'input' => 3, 'display_at' => ['']]);

        $this->assertNotEmpty(session('errors')->get('display_at'), 'the admin is told why, not only that nothing changed');
        $this->assertSame(['qa_strip_a'], $this->types($banner));
    }

    public function test_an_approval_over_an_off_future_placement_switches_it_on_and_adds_the_paid_hours_to_its_end(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 10, 'duration_unit' => 'hours', 'created_at' => now()]);
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['status' => 0]);
        $old = $this->end($display);
        $id = $this->requestRow($banner, 'qa_strip_a', 'pending', 4, $admin->id);

        app(BannerRequestDecisions::class)->approve($id, $admin->id, 'qa');

        $this->assertSame(1, (int) $display->fresh()->status, 'the extension branch writes the status too');
        $this->assertSame($old->copy()->addHours(4)->getTimestamp(), $this->end($display)->getTimestamp());
    }

    public function test_showing_the_banner_in_a_country_never_cuts_a_paid_country_placement_even_when_the_model_hooks_do_not_run(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $display = $this->paid($banner, 'qa_strip_a', 200, $admin->id);
        $end = $this->end($display);

        // the service's own check, not the display hook's: with the hooks off a naive save would overwrite the end
        HomeCarouselDisplay::withoutEvents(fn () => app(\Modules\Banners\Services\BannerMarketplaceService::class)->showInCountry($banner, 1, 1, 1));

        $this->assertTrue($end->equalTo($this->end($display)), 'the paid end is kept');
        $this->assertSame(200, (int) $display->fresh()->duration);
    }

    public function test_the_display_sync_keeps_a_paid_placement_even_when_the_form_guard_does_not_run(): void
    {
        $admin = $this->editor();
        $banner = $this->banner();
        $this->paid($banner, 'qa_strip_a', 5, $admin->id);
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_b', 'duration' => 1, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);

        // an approval that lands between the form guard and the sync is the same as the guard never having run
        request()->merge(['display_at' => [''], 'form' => 1, 'input' => 1]);
        $sync = new \ReflectionMethod(HomeCarouselController::class, 'syncDisplays');
        $sync->invoke((new \ReflectionClass(HomeCarouselController::class))->newInstanceWithoutConstructor(), $banner);

        $this->assertSame(['qa_strip_a'], $this->types($banner), 'the free placement goes, the paid one stays');
    }
}
