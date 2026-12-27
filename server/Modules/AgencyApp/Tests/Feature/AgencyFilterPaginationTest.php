<?php

namespace Modules\AgencyApp\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * SCROLLING THE AGENCY LIST HAS TO REACH THE SECOND PAGE.
 *
 * Code under test:
 *   Modules/AgencyApp/Repositories/AgencyRepository.php::getAgencyByFilter
 *   Modules/AgencyApp/Http/Controllers/Api/V2/AgencyAppController.php::agency_filter
 *
 * The list was built on `cursorPaginate()` while the app pages with `?page=N`
 * and reads `paginates.meta.last_page`. A cursor paginator walks with
 * `?cursor=`; it ignores `page` entirely — so every page the app asked for
 * returned the FIRST page again. Measured on the demo before the fix: page 1,
 * 2 and 3 all returned ids [2, 9] and `paginates` was `null` on all three.
 *
 * `paginates` was null for a second, independent reason: `agency_filter`
 * returned `Common::apiResponse(1, '', $data)` with the paginator buried inside
 * a plain array, and that helper only builds pagination meta when it is told
 * which key holds it. And even had it been told, a CursorPaginator carries
 * neither `current_page` nor `last_page` (see Common::paginationData), which
 * are the only two fields the app reads.
 *
 * It was dormant because the page size is 10 and the demo has 5 agencies — page
 * one held everything. It would have started losing agencies at the eleventh.
 *
 * Locked here:
 *   1. page 2 returns DIFFERENT agencies than page 1 (the actual bug).
 *   2. `paginates.meta.current_page` / `last_page` are present and correct —
 *      the exact two keys PaginatesModel.fromJson reads.
 *   3. the rows stay FilterAgencyResource-shaped, not raw models: naming the
 *      pagination key makes the helper swap in the paginator's collection, and
 *      that collection must still be the mapped resources.
 *   4. walking every page yields each agency exactly once — no repeats, none
 *      missing.
 *   5. per_page from the client is capped, so the list cannot be used to pull
 *      the whole table in one request.
 */
class AgencyFilterPaginationTest extends TestCase
{
    use DatabaseTransactions;

    /** Ids of the agencies this test created, in the order the endpoint sorts them. */
    private array $seededIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        // agency_filter refuses with 422 unless the feature is on.
        Cache::put('host_agency', true, 600);
    }

    /** A host agency (type=1 — the global HostAgencyScope only ever sees those). */
    private function makeAgency(string $name): int
    {
        return DB::table('agencies')->insertGetId([
            'type'         => 1,
            'owner_id'     => 0,
            'name'         => $name,
            'status'       => 1,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    private function actor(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name'       => 'QA-AGENCY-PAGER',
            'uid'       => 'qa' . substr((string) microtime(true) * 1000, -8),
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Sanctum::actingAs(\App\Models\User::find($userId));
    }

    /** Twelve agencies so a page size of 10 genuinely spills onto a second page. */
    private function seedTwelveAgencies(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->seededIds[] = $this->makeAgency(sprintf('QA Pager Agency %02d', $i));
        }
        sort($this->seededIds); // the endpoint orders by id
    }

    private function fetchPage(int $page, ?int $perPage = null): array
    {
        $url = '/api/agencies/filter?keyword=&page=' . $page
            . ($perPage !== null ? '&per_page=' . $perPage : '');

        $response = $this->postJson($url);
        $response->assertOk();

        return $response->json();
    }

    private function idsOf(array $body): array
    {
        return array_map(
            static fn ($a) => $a['id'],
            $body['data']['agencies'] ?? []
        );
    }

    public function test_second_page_returns_different_agencies_than_the_first(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        $first  = $this->idsOf($this->fetchPage(1));
        $second = $this->idsOf($this->fetchPage(2));

        $this->assertNotEmpty($first, 'page 1 came back empty');
        $this->assertNotEmpty($second, 'page 2 came back empty — the list can never grow');

        // The whole bug in one assertion: these two used to be identical.
        $this->assertNotEquals($first, $second, 'page 2 repeated page 1');
        $this->assertEmpty(
            array_intersect($first, $second),
            'the same agency appeared on both pages'
        );
    }

    public function test_paginates_carries_the_two_fields_the_app_reads(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        $body = $this->fetchPage(1);

        // PaginatesModel.fromJson reads exactly meta.current_page and
        // meta.last_page — nothing else. Both were absent before.
        $this->assertIsArray($body['paginates'] ?? null, 'paginates was null');
        $this->assertSame(1, $body['paginates']['meta']['current_page']);
        $this->assertGreaterThanOrEqual(
            2,
            $body['paginates']['meta']['last_page'],
            'last_page must see past page one, or the app never paginates'
        );

        $this->assertSame(2, $this->fetchPage(2)['paginates']['meta']['current_page']);
    }

    public function test_rows_stay_resource_shaped_not_raw_models(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        $agencies = $this->fetchPage(1)['data']['agencies'];
        $this->assertNotEmpty($agencies);

        // Naming the pagination key makes the helper replace the payload with
        // the paginator's own collection. That collection is the MAPPED
        // resources (collectResource calls setCollection on the paginator), so
        // the resource's own field set must survive — a raw model would leak
        // columns the resource deliberately hides.
        $row = $agencies[0];
        $this->assertArrayHasKey('id', $row);
        $this->assertArrayNotHasKey('password', $row, 'a raw agency model leaked');
        $this->assertArrayNotHasKey('Shipping_agency', $row, 'a raw agency model leaked');
    }

    public function test_walking_every_page_yields_each_agency_exactly_once(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        $first    = $this->fetchPage(1);
        $lastPage = $first['paginates']['meta']['last_page'];
        $this->assertLessThanOrEqual(50, $lastPage, 'guard against a runaway walk');

        $seen = $this->idsOf($first);
        for ($page = 2; $page <= $lastPage; $page++) {
            $seen = array_merge($seen, $this->idsOf($this->fetchPage($page)));
        }

        $this->assertSame(
            count($seen),
            count(array_unique($seen)),
            'an agency was served on more than one page'
        );

        // Every agency this test created must appear somewhere in the walk.
        $missing = array_diff($this->seededIds, $seen);
        $this->assertEmpty($missing, 'agencies never reachable by paging: ' . implode(',', $missing));
    }

    public function test_client_cannot_ask_for_an_unbounded_page(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        $body = $this->fetchPage(1, 5000);

        $this->assertSame(50, $body['paginates']['meta']['per_page']);
        $this->assertLessThanOrEqual(50, count($this->idsOf($body)));
    }

    /**
     * `(int) '0'` and `(int) 'abc'` are both 0, and paginate(0) divides by zero
     * working out lastPage. The floor is load-bearing, not decoration.
     */
    public function test_a_zero_or_junk_page_size_cannot_crash_the_list(): void
    {
        $this->actor();
        $this->seedTwelveAgencies();

        foreach (['0', 'abc', '-5'] as $junk) {
            $response = $this->postJson('/api/agencies/filter?keyword=&page=1&per_page=' . $junk);
            $response->assertOk();

            $body = $response->json();
            $this->assertSame(1, $body['paginates']['meta']['per_page'], "per_page={$junk}");
            $this->assertGreaterThanOrEqual(1, $body['paginates']['meta']['last_page']);
        }
    }

    /**
     * The app list and the panel's Host Agencies grid are the same list:
     * an application still waiting in Request Agencies
     * (additional_infos.status = 0) appears in neither, and once accepted
     * (status = 1) it appears in both.
     */
    public function test_a_pending_application_is_not_listed_until_accepted(): void
    {
        $this->actor();
        $pending = $this->makeAgency('QA Pending Agency');
        $accepted = $this->makeAgency('QA Accepted Agency');
        DB::table('additional_infos')->insert([
            ['agency_id' => $pending, 'status' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['agency_id' => $accepted, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $ids = $this->idsOf($this->fetchPage(1, 50));

        $this->assertNotContains($pending, $ids);
        $this->assertContains($accepted, $ids);
    }
}
