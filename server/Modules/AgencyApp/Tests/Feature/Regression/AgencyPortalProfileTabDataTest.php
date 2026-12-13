<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\ProfileTabData;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;

/**
 * The data the agencies feature gives the portals' user profile: 'portal.user-agency' (the joins); no 'portal.earnings' (a portal sees no money).
 * Real rows through the registered loaders: the order (newest id first), the year / month / join_date filters and the page of each tab.
 */
class AgencyPortalProfileTabDataTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ProfileTabData::flush();
        AgencyAppServiceProvider::registerProfileTabData();
    }

    protected function tearDown(): void
    {
        ProfileTabData::flush();
        parent::tearDown();
    }

    private function load(string $key, User $user, array $query = []): array
    {
        $request = Request::create('/profile', 'GET', $query);
        app()->instance('request', $request);

        return ProfileTabData::load($key, $user, $request);
    }

    private function join(int $userId, string $joinDate): int
    {
        return (int) DB::table('users_joined_agencies')->insertGetId([
            'agency_id' => 0, 'user_id' => $userId, 'type' => 1, 'join_date' => $joinDate, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ids($page): array
    {
        return $page->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** agencies 1.7.13 (Karam's crawl 11-12, A12): a portal profile has no earnings tab, so the feature registers no data for one */
    public function test_the_portals_have_no_earnings_loader(): void
    {
        $this->assertArrayNotHasKey('portal.earnings', ProfileTabData::registered());
        $this->assertSame('agencies', ProfileTabData::registered()['portal.user-agency'] ?? null);
    }

    public function test_the_joins_are_newest_first_filtered_by_join_date_and_paged_by_user_agency_page(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $ids = [];
        foreach (['2031-03-05', '2031-01-09', '2031-02-02', '2031-03-05', '2031-06-30', '2031-04-04', '2031-05-05', '2031-07-07', '2031-08-08', '2031-09-09', '2031-10-10', '2031-11-11'] as $date) {
            $ids[] = $this->join($user->id, $date . ' 10:00:00');
        }
        $this->join($other->id, '2031-03-05 10:00:00');
        $newestFirst = array_reverse($ids);

        $first = $this->load('portal.user-agency', $user)['userJoinAgencies'];
        $this->assertSame(12, $first->total(), "the user's rows only");
        $this->assertSame(array_slice($newestFirst, 0, 10), $this->ids($first), 'newest id first, 10 a page');
        $this->assertSame('user_agency_page', $first->getPageName());

        $second = $this->load('portal.user-agency', $user, ['user_agency_page' => 2])['userJoinAgencies'];
        $this->assertSame(array_slice($newestFirst, 10), $this->ids($second));

        // the join date: the two joins of that day, newest id first; a day without a join gives none
        $byDate = $this->load('portal.user-agency', $user, ['join_date' => '2031-03-05'])['userJoinAgencies'];
        $this->assertSame([$ids[3], $ids[0]], $this->ids($byDate));
        $this->assertSame([], $this->ids($this->load('portal.user-agency', $user, ['join_date' => '2031-03-06'])['userJoinAgencies']));
    }
}
