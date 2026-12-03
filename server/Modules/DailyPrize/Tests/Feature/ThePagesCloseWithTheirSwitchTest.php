<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Features\FeatureScreens;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The pages of the daily prize and of the daily tasks add-on close with their own app switch (FeatureScreenGuard answers 403 on them),
 * each page by the switch of its OWN feature: closing daily_tasks shuts the days / tasks / rewards pages and leaves the check-in
 * pages open, and the other way round. The days page used to be closed by a route middleware naming another feature's switch
 * (achievement); the screens registry carries it now, the same for all four pages.
 */
final class ThePagesCloseWithTheirSwitchTest extends TestCase
{
    use DatabaseTransactions;

    private function switch(string $slug, int $status): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget("app_feature_status_{$slug}");
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_daily_tasks');
        Cache::forget('app_feature_status_daily_prize');
        parent::tearDown();
    }

    public function test_each_page_is_closed_by_the_switch_of_its_own_feature(): void
    {
        $screens = app(FeatureScreens::class);
        $this->switch('daily_prize', 1);
        $this->switch('daily_tasks', 0);

        foreach (['admin/days', 'admin/days/3/edit'] as $path) {
            $this->assertSame('daily_tasks', $screens->closedFeatureForPath($path), $path);
        }
        // the day's task and reward pages have the day in the middle of the path: the guard reads them by the route's registered uri
        foreach (['admin/{day_id}/day-tasks', 'admin/{day_id}/day-tasks/create', 'admin/{day_id}/day-rewards/{id}/edit'] as $uri) {
            $this->assertSame('daily_tasks', $screens->closedFeatureForRouteUri($uri), $uri);
        }
        foreach (['admin/daily-gift-types', 'admin/daily-gifts/1', 'admin/daily-gifts/1/create'] as $path) {
            $this->assertNull($screens->closedFeatureForPath($path), "{$path}: closing the add-on leaves the check-in pages open");
        }

        $this->switch('daily_tasks', 1);
        $this->switch('daily_prize', 0);

        foreach (['admin/daily-gift-types', 'admin/daily-gifts/1', 'admin/daily-gifts/1/create'] as $path) {
            $this->assertSame('daily_prize', $screens->closedFeatureForPath($path), $path);
        }
        $this->assertNull($screens->closedFeatureForPath('admin/days'), 'and closing the daily prize does not touch the add-on switch');
    }
}
