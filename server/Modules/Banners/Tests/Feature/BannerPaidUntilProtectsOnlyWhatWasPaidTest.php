<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\TestCase;

/**
 * A placement a country paid for is protected from the admin's edits until what it paid for has ended (paid_until, written when the
 * request is approved), not for as long as some old approved request exists. Before, a request approved three months ago kept
 * locking a placement the admin had put in the same slot since: he could not switch it off, remove it or delete the banner.
 */
final class BannerPaidUntilProtectsOnlyWhatWasPaidTest extends TestCase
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
        $this->adminId = (int) DB::table('admin_users')->insertGetId(['email' => 'paiduntil-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'paid until', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function banner(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal', 'form' => 2, 'input' => 30, 'sort' => 1]);
    }

    private function request(HomeCarousel $banner, string $type, string $status, int $hours, ?Carbon $decidedAt, ?Carbon $paidUntil): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->adminId, 'home_carousel_id' => $banner->id, 'coins_deducted' => 50, 'status' => $status, 'notes' => 'display_' . $type, 'hours' => $hours,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => 910001,
            'decided_at' => $decidedAt?->format('Y-m-d H:i:s.u'), 'paid_until' => $paidUntil?->format('Y-m-d H:i:s'),
            'created_at' => ($decidedAt ?? now())->copy()->subMinute(), 'updated_at' => $decidedAt ?? now(),
        ]);
    }

    private function adminDisplay(HomeCarousel $banner, string $type = 'qa_strip_a'): HomeCarouselDisplay
    {
        return HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $type, 'duration' => 30, 'duration_unit' => 'days', 'status' => 1, 'created_at' => now()]);
    }

    private function column(int $request): ?string
    {
        $value = DB::table('superadmin_banner_requests')->where('id', $request)->value('paid_until');

        return $value === null ? null : Carbon::parse($value)->format('Y-m-d H:i:s');
    }

    public function test_a_request_approved_long_ago_does_not_lock_a_placement_the_admin_put_there_since(): void
    {
        $banner = $this->banner();
        $this->request($banner, 'qa_strip_a', 'approved', 5, now()->subMonths(3), now()->subMonths(3)->addHours(5));
        $display = $this->adminDisplay($banner);

        $this->assertSame([], $banner->paidRunningPlacements(), 'what was paid for ended months ago');
        $this->assertTrue($display->update(['status' => 0]), 'the admin switches his placement off');
        $this->assertTrue(HomeCarouselDisplay::findOrFail($display->id)->delete(), 'and removes it');
        $this->assertTrue($banner->update(['enable' => 0]));
        $this->assertTrue((bool) $banner->delete());
    }

    public function test_a_paid_until_later_than_the_decision_plus_the_hours_keeps_protecting(): void
    {
        $banner = $this->banner();
        // the second, extending approval: decided 10 hours ago for 5 hours, but the placement it put on show runs 20 hours more
        $this->request($banner, 'qa_strip_a', 'approved', 5, now()->subHours(10), now()->addHours(20));
        $display = $this->adminDisplay($banner);

        $this->assertSame(['qa_strip_a'], $banner->paidRunningPlacements());
        $this->assertFalse($display->update(['status' => 0]));
    }

    public function test_a_row_without_paid_until_is_protected_for_the_decision_plus_its_hours(): void
    {
        $banner = $this->banner();
        $this->request($banner, 'qa_strip_a', 'approved', 5, now(), null);
        $this->adminDisplay($banner);
        $this->assertSame(['qa_strip_a'], $banner->paidRunningPlacements());

        DB::table('superadmin_banner_requests')->where('home_carousel_id', $banner->id)->update(['decided_at' => now()->subHours(6)->format('Y-m-d H:i:s.u')]);
        $this->assertSame([], $banner->fresh()->paidRunningPlacements());
    }

    public function test_the_approval_records_the_end_of_what_was_paid_for(): void
    {
        $banner = $this->banner();
        $fresh = $this->request($banner, 'qa_strip_b', 'pending', 9, null, null);
        app(BannerRequestDecisions::class)->approve($fresh, $this->adminId, 'qa');
        $discover = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_b')->firstOrFail();
        $this->assertSame(Carbon::parse($discover->end_at)->format('Y-m-d H:i:s'), $this->column($fresh), 'a placement started by the approval');

        $display = HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 2, 'duration_unit' => 'months', 'created_at' => now()]);
        $extending = $this->request($banner, 'qa_strip_a', 'pending', 5, null, null);
        app(BannerRequestDecisions::class)->approve($extending, $this->adminId, 'qa');
        $this->assertSame(Carbon::parse($display->fresh()->end_at)->format('Y-m-d H:i:s'), $this->column($extending), 'a placement lengthened by the approval');

        $rejected = $this->request($banner, 'qa_strip_a', 'pending', 5, null, null);
        app(BannerRequestDecisions::class)->reject($rejected, $this->adminId, 'qa');
        $this->assertNull($this->column($rejected), 'a rejection pays for nothing');
    }

    public function test_the_migration_fills_the_approved_rows_that_have_no_paid_until_and_touches_nothing_else(): void
    {
        $banner = $this->banner();
        $decided = now()->subDays(10)->startOfSecond();
        $old = $this->request($banner, 'qa_strip_a', 'approved', 5, $decided, null);
        $kept = $this->request($banner, 'qa_strip_b', 'approved', 5, $decided, now()->addDays(2)->startOfSecond());
        $pending = $this->request($banner, 'qa_strip_a', 'pending', 5, null, null);
        $noDecision = $this->request($banner, 'qa_strip_b', 'approved', 3, null, null);
        DB::table('superadmin_banner_requests')->where('id', $noDecision)->update(['updated_at' => $decided->format('Y-m-d H:i:s')]);

        $migration = require dirname(__DIR__, 2) . '/Database/Migrations/2026_11_03_110000_add_paid_until_to_banner_requests.php';
        $migration->up();
        $migration->up();

        $this->assertSame($decided->copy()->addHours(5)->format('Y-m-d H:i:s'), $this->column($old), 'the decision plus the paid hours');
        $this->assertSame(now()->addDays(2)->startOfSecond()->format('Y-m-d H:i:s'), $this->column($kept), 'a value that is there stays');
        $this->assertNull($this->column($pending));
        $this->assertSame($decided->copy()->addHours(3)->format('Y-m-d H:i:s'), $this->column($noDecision), 'no decision date: the last update');
    }
}
