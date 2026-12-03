<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Events\BannerRequestApproved;
use Modules\Banners\Events\BannerRequestRejected;
use Modules\Banners\Services\BannerPlacementNotApplied;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\TestCase;

/**
 * Approving a request puts the hours the country paid for on the banner. Where the banner already shows in that placement the end moves
 * from its CURRENT end by exactly those hours, whatever unit the admin counted the placement in (a month is not 720 hours: the end used
 * to be recomputed from the start, came out earlier than the current one, and the placement guard refused the "cut" in silence while the
 * approval committed and the coins stayed paid). And an approval whose write does not land is never taken: the request is rejected and
 * the payer told the coins are owed back.
 */
final class BannerApprovalLengthensExactlyTest extends TestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    use DatabaseTransactions;

    private int $adminId;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        $this->adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'lengthen-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lengthen', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function banner(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 3, 'sort' => 1]);
    }

    private function pending(HomeCarousel $banner, string $type, int $hours, int $coins = 50): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->adminId, 'home_carousel_id' => $banner->id, 'coins_deducted' => $coins, 'status' => 'pending', 'notes' => 'display_' . $type, 'hours' => $hours,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function approve(int $request): ?BannerRequest
    {
        return app(BannerRequestDecisions::class)->approve($request, $this->adminId, 'qa');
    }

    private function statusOf(int $request): string
    {
        return (string) DB::table('superadmin_banner_requests')->where('id', $request)->value('status');
    }

    /** @return array<string, array{0:string, 1:int}> */
    public static function units(): array
    {
        return ['hours' => ['hours', 50], 'days' => ['days', 3], 'months' => ['months', 2]];
    }

    /**
     * @dataProvider units
     */
    public function test_the_approval_lengthens_a_running_placement_from_its_current_end_by_exactly_the_paid_hours(string $unit, int $count): void
    {
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => $count, 'duration_unit' => $unit, 'created_at' => now()->subHour()]);
        $old = Carbon::parse($display->fresh()->end_at);
        $id = $this->pending($banner, 'qa_strip_a', 5);

        $row = $this->approve($id);

        $this->assertNotNull($row);
        $this->assertSame('approved', $this->statusOf($id));
        $this->assertSame($old->copy()->addHours(5)->getTimestamp(), Carbon::parse($display->fresh()->end_at)->getTimestamp(), "a placement counted in {$unit}: its end plus the 5 paid hours, to the second");
        $this->assertSame(1, (int) $display->fresh()->status);
    }

    public function test_two_approvals_in_a_row_each_add_their_own_hours(): void
    {
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 2, 'duration_unit' => 'months', 'created_at' => now()]);
        $old = Carbon::parse($display->fresh()->end_at);

        $this->approve($this->pending($banner, 'qa_strip_a', 5));
        $this->approve($this->pending($banner, 'qa_strip_a', 7));

        $this->assertSame($old->copy()->addHours(12)->getTimestamp(), Carbon::parse($display->fresh()->end_at)->getTimestamp());
    }

    public function test_an_approval_with_no_running_placement_starts_it_now_for_the_paid_hours(): void
    {
        $banner = $this->banner();
        $id = $this->pending($banner, 'qa_strip_b', 9);
        $before = now()->addHours(9)->getTimestamp();

        $this->approve($id);

        $end = Carbon::parse(HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_b')->value('end_at'))->getTimestamp();
        $this->assertGreaterThanOrEqual($before, $end);
        $this->assertLessThanOrEqual(now()->addHours(9)->getTimestamp(), $end);
    }

    public function test_an_approval_that_cannot_write_its_placement_is_not_taken_and_the_request_is_rejected(): void
    {
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 2, 'duration_unit' => 'months', 'created_at' => now()]);
        $old = Carbon::parse($display->fresh()->end_at);
        $id = $this->pending($banner, 'qa_strip_a', 5, 70);

        // whatever stops the write (a guard, a hook, a database error that is swallowed): the model answers false
        Event::listen('eloquent.updating: ' . HomeCarouselDisplay::class, fn () => false);
        $seen = [];
        Event::listen(BannerRequestRejected::class, function (BannerRequestRejected $event) use (&$seen) {
            $seen[] = ['rejected', $event->requestId, $event->coinsPaid];
        });
        Event::listen(BannerRequestApproved::class, function () use (&$seen) {
            $seen[] = ['approved'];
        });

        try {
            $this->approve($id);
            $this->fail('the approval of a placement that was not written must not succeed');
        } catch (BannerPlacementNotApplied) {
        }

        $this->assertSame('rejected', $this->statusOf($id), 'never "approved" without its time on show');
        $this->assertSame([['rejected', $id, 70]], $seen, 'the rejection is told once, after the commit, and no approval is announced');
        $this->assertSame($old->getTimestamp(), Carbon::parse(HomeCarouselDisplay::find($display->id)->end_at)->getTimestamp());
    }

    public function test_an_approval_on_a_placement_with_no_end_leaves_it_with_no_end(): void
    {
        $banner = $this->banner();
        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $this->assertNull($display->fresh()->end_at);
        $id = $this->pending($banner, 'qa_strip_a', 5);

        $row = $this->approve($id);

        $this->assertNotNull($row);
        $this->assertSame('approved', $this->statusOf($id));
        $fresh = $display->fresh();
        $this->assertNull($fresh->end_at, 'a lifetime placement stays lifetime: the approval must not turn it into five hours');
        $this->assertSame('lifetime', $fresh->duration_unit);
        $this->assertSame(1, (int) $fresh->status);
        $paidUntil = Carbon::parse(DB::table('superadmin_banner_requests')->where('id', $id)->value('paid_until'));
        $this->assertEqualsWithDelta(now()->addHours(5)->getTimestamp(), $paidUntil->getTimestamp(), 3700, 'what was paid for is still recorded, so it protects the placement only for the paid hours');
    }
}
