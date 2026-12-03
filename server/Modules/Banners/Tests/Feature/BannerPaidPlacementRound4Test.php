<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Banners\Admin\Controllers\BannerRequestController;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Services\BannerPlacementNotApplied;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * What a country paid for, attacked again: a delete id that MySQL reads as a number but the guard did not ("969abc", "+972", "973.0",
 * "974e0", "979%20"), the controller's answer when an approval cannot be written, a paid placement that is not put on show or is not
 * exactly what was meant (the read-back), and a model save that ends a paid placement before what was paid for.
 */
final class BannerPaidPlacementRound4Test extends TestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    use DatabaseTransactions;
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

    /** @param  list<string>  $slugs */
    private function admin(array $slugs): Admin
    {
        $role = $this->adminRoleId('r4-' . uniqid(), ['name' => 'round 4']);
        foreach ($slugs as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'r4-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'r4', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        return Admin::findOrFail($id);
    }

    private function banner(string $img = 'banners/qa.webp'): HomeCarousel
    {
        return HomeCarousel::create(['img' => $img, 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 3, 'sort' => 1]);
    }

    private function request(HomeCarousel $banner, int $adminId, string $status, string $type, int $hours, ?string $paidUntil = null): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $adminId, 'home_carousel_id' => $banner->id, 'coins_deducted' => 50, 'status' => $status, 'notes' => 'display_' . $type, 'hours' => $hours,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001, 'decided_at' => $status === 'approved' ? now()->format('Y-m-d H:i:s.u') : null,
            'paid_until' => $paidUntil, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function statusOf(int $request): string
    {
        return (string) DB::table('superadmin_banner_requests')->where('id', $request)->value('status');
    }

    private function approve(int $request, int $adminId): void
    {
        app(BannerRequestDecisions::class)->approve($request, $adminId, 'r4');
    }

    /** @return array<string, array{0:string}> */
    public static function idShapes(): array
    {
        return [
            'letters after' => ['%dabc'], 'plus sign' => ['+%d'], 'decimal point' => ['%d.0'], 'exponent' => ['%de0'], 'percent twenty' => ['%d%%20'],
        ];
    }

    /**
     * @dataProvider idShapes
     */
    public function test_an_id_that_is_not_plain_digits_is_refused_and_the_image_of_a_paid_banner_stays(string $shape): void
    {
        $admin = $this->admin(['browse-banner', 'create-banner', 'edit-banner', 'delete-banner']);
        $disk = Storage::disk(config('admin.upload.disk'));
        $path = 'banners/r4-' . uniqid() . '.webp';
        $disk->put($path, 'x');
        $banner = $this->banner($path);
        $this->request($banner, $admin->id, 'approved', 'qa_strip_a', 5);
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 5, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);

        $token = sprintf($shape, $banner->id);
        $response = $this->call('DELETE', '/admin/home_carousels/' . rawurlencode($token), [], [], [], self::HDR);
        $imageStays = $disk->exists($path);
        $disk->delete($path);

        $this->assertSame(422, $response->getStatusCode(), $token);
        $this->assertFalse($response->json('status'), $token);
        $this->assertNotNull(HomeCarousel::find($banner->id), $token);
        $this->assertTrue($imageStays, 'the image of a banner that stays was deleted: ' . $token);
    }

    public function test_plain_ids_still_go_through_the_guard_as_before(): void
    {
        $this->assertNull(HomeCarousel::refusalToDeleteAny(''));
        $free = $this->banner();
        $this->assertNull(HomeCarousel::refusalToDeleteAny((string) $free->id));
        $this->assertNull(HomeCarousel::refusalToDeleteAny($free->id . ','), 'a trailing comma names nothing more');
        $this->assertNotNull(HomeCarousel::refusalToDeleteAny(' ' . $free->id . ' , ' . $free->id), 'a banner named twice refuses the whole list');
        $this->assertNotNull(HomeCarousel::refusalToDeleteAny($free->id . ',0' . $free->id), '5 and 05 are the same banner');
        $this->assertNotNull(HomeCarousel::refusalToDeleteAny($free->id . ',2000000000'), 'a banner that does not exist refuses the whole list');
        $this->assertNull(HomeCarousel::refusalToDeleteAny(' ' . $free->id . ' , '));

        $paid = $this->banner();
        $this->request($paid, $this->admin([])->id, 'approved', 'qa_strip_a', 5);
        HomeCarouselDisplay::create(['home_carousel_id' => $paid->id, 'display_type' => 'qa_strip_a', 'duration' => 5, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        $this->assertNotNull(HomeCarousel::refusalToDeleteAny($free->id . ',' . $paid->id));
        $this->assertNotNull(HomeCarousel::refusalToDeleteAny($free->id . ',abc'));
    }

    public static function wholeListRefusals(): array
    {
        return ['named twice' => ['%d,%d'], 'a missing one after' => ['%d,2000000000'], 'a missing one before' => ['2000000000,%d']];
    }

    /**
     * @dataProvider wholeListRefusals
     */
    public function test_a_list_that_names_a_banner_twice_or_one_that_is_not_there_deletes_nothing(string $shape): void
    {
        $this->admin(['browse-banner', 'create-banner', 'edit-banner', 'delete-banner']);
        $free = $this->banner();
        $other = $this->banner();

        $token = str_replace('%d', (string) $free->id, $shape);
        $response = $this->call('DELETE', '/admin/home_carousels/' . $token . ',' . $other->id, [], [], [], self::HDR);

        $this->assertSame(422, $response->getStatusCode(), $token);
        $this->assertNotNull(HomeCarousel::find($free->id), $token);
        $this->assertNotNull(HomeCarousel::find($other->id), $token);
    }

    public function test_an_unpaid_banner_is_still_deleted_over_http(): void
    {
        $this->admin(['browse-banner', 'create-banner', 'edit-banner', 'delete-banner']);
        $banner = $this->banner('banners/r4-free-' . uniqid() . '.webp');
        $response = $this->call('DELETE', '/admin/home_carousels/' . $banner->id, [], [], [], self::HDR);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull(HomeCarousel::find($banner->id));
    }

    public function test_the_controller_answers_422_and_rejects_when_the_placement_cannot_be_written(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 2, 'duration_unit' => 'months', 'created_at' => now()]);
        $id = $this->request($banner, $admin->id, 'pending', 'qa_strip_a', 5);
        Event::listen('eloquent.updating: ' . HomeCarouselDisplay::class, fn () => false);

        $response = app(BannerRequestController::class)->approve((string) $id);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(json_decode($response->getContent(), true)['success']);
        $this->assertSame('rejected', $this->statusOf($id));
    }

    public function test_a_paid_placement_with_no_end_that_is_off_is_switched_on_by_the_approval(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        DB::table('home_carousel_displays')->where('id', $display->id)->update(['status' => 0]);
        $id = $this->request($banner, $admin->id, 'pending', 'qa_strip_a', 5);

        $this->approve($id, $admin->id);

        $written = HomeCarouselDisplay::find($display->id);
        $this->assertSame('approved', $this->statusOf($id));
        $this->assertSame(1, (int) $written->status, 'a paid placement must be on show');
        $this->assertNotNull($written->end_at, 'it was off: it gets the paid hours as its time on show');
    }

    /** @return array<string, array{0:string, 1:array<string, mixed>}> what a hook does to the row right after the approval wrote it */
    public static function wrongWrites(): array
    {
        return [
            'switched off' => ['running', ['status' => 0]],
            'no end' => ['running', ['end_at' => null]],
            'an hour later' => ['running', ['end_at' => '+1 hour']],
            'a new row, switched off' => ['new', ['status' => 0]],
            'a new row, no end' => ['new', ['end_at' => null]],
            'a new row, an hour earlier' => ['new', ['end_at' => '-1 hour']],
            'an expired one, switched off' => ['expired', ['status' => 0]],
        ];
    }

    /**
     * @dataProvider wrongWrites
     *
     * @param  array<string, mixed>  $change
     */
    public function test_a_write_that_does_not_land_as_meant_rejects_the_request_instead_of_taking_the_coins(string $shape, array $change): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        if ($shape === 'running') {
            HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 10, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        } elseif ($shape === 'expired') {
            HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 1, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()->subDay()]);
        }
        $id = $this->request($banner, $admin->id, 'pending', 'qa_strip_a', 5);

        $table = (new HomeCarouselDisplay)->getTable();
        $listener = function ($display) use ($table, $change) {
            $row = $change;
            if (isset($row['end_at']) && is_string($row['end_at'])) {
                $row['end_at'] = \Carbon\Carbon::parse($display->fresh()->end_at)->modify($row['end_at'])->format('Y-m-d H:i:s');
            }
            DB::table($table)->where('id', $display->getKey())->update($row);
        };
        Event::listen('eloquent.saved: ' . HomeCarouselDisplay::class, $listener);

        try {
            $this->approve($id, $admin->id);
            $this->fail('the approval took the coins although the placement is not what was paid for');
        } catch (BannerPlacementNotApplied) {
            $this->assertSame('rejected', $this->statusOf($id));
            $this->assertNull(DB::table('superadmin_banner_requests')->where('id', $id)->value('paid_until'));
        }
    }

    /** @return array<string, array{0:array<string, mixed>}> what happens to a placement with no end while its approval is being written */
    public static function changesUnderTheApproval(): array
    {
        return [
            'it is switched off' => [['status' => 0]],
            'it gets an end' => [['end_at' => '+30 days']],
        ];
    }

    /**
     * @dataProvider changesUnderTheApproval
     *
     * @param  array<string, mixed>  $change
     */
    public function test_a_placement_with_no_end_that_changes_under_the_approval_fails_the_approval(array $change): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $id = $this->request($banner, $admin->id, 'pending', 'qa_strip_a', 5);
        $row = $change;
        if (isset($row['end_at'])) {
            $row['end_at'] = now()->modify($row['end_at'])->format('Y-m-d H:i:s');
        }
        $done = false;
        // right after the approval loaded the placement (it holds it as it was) and before it looks again
        Event::listen('eloquent.retrieved: ' . HomeCarouselDisplay::class, function () use ($display, $row, &$done) {
            if (! $done) {
                $done = true;
                DB::table('home_carousel_displays')->where('id', $display->id)->update($row);
            }
        });

        try {
            $this->approve($id, $admin->id);
            $this->fail('the approval was taken over a placement that changed under it');
        } catch (BannerPlacementNotApplied) {
            $this->assertSame('rejected', $this->statusOf($id));
        }
    }

    public function test_the_approval_records_where_the_paid_placement_ends(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 10, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        $id = $this->request($banner, $admin->id, 'pending', 'qa_strip_a', 5);

        $this->approve($id, $admin->id);

        $paidUntil = DB::table('superadmin_banner_requests')->where('id', $id)->value('paid_until');
        $this->assertNotNull($paidUntil);
        $this->assertSame(\Carbon\Carbon::parse($display->fresh()->end_at)->format('Y-m-d H:i:s'), \Carbon\Carbon::parse($paidUntil)->format('Y-m-d H:i:s'));
    }

    public function test_a_model_save_cannot_end_a_paid_placement_for_good_with_an_end_before_what_was_paid(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $this->approve($this->request($banner, $admin->id, 'pending', 'qa_strip_a', 50), $admin->id);

        $saved = HomeCarouselDisplay::find($display->id)->update(['duration' => 1, 'duration_unit' => 'hours']);

        $this->assertFalse($saved);
        $this->assertNull(HomeCarouselDisplay::find($display->id)->end_at);
        $this->assertSame('lifetime', HomeCarouselDisplay::find($display->id)->duration_unit);
    }

    public function test_a_model_save_cannot_end_a_paid_placement_before_its_paid_until_but_can_go_past_it(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 3, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        $this->request($banner, $admin->id, 'approved', 'qa_strip_a', 10, now()->addHours(10)->format('Y-m-d H:i:s'));

        // longer than it was, still short of what was paid for
        $this->assertFalse(HomeCarouselDisplay::find($display->id)->update(['duration' => 5]));
        $this->assertSame(3, (int) HomeCarouselDisplay::find($display->id)->duration);

        $this->assertTrue(HomeCarouselDisplay::find($display->id)->update(['duration' => 12]));
        $this->assertSame(12, (int) HomeCarouselDisplay::find($display->id)->duration);
    }

    public function test_an_end_before_the_paid_until_of_another_placement_is_not_blocked(): void
    {
        $admin = $this->admin(['edit-country-banners']);
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_b', 'duration' => 3, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);
        $this->request($banner, $admin->id, 'approved', 'qa_strip_a', 10, now()->addHours(10)->format('Y-m-d H:i:s'));

        $this->assertTrue(HomeCarouselDisplay::find($display->id)->update(['duration' => 5]));
    }
}
