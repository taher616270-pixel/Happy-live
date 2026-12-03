<?php

namespace Modules\Live\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The live-rooms list takes 30 streams to a page, and what a page costs does not grow with its rows: the owner and the number of viewers of every
 * stream are read by the page's own queries, never by one query per row. A page of 5 and a page of 30 run the same number of queries.
 */
class LiveStreamsListQueryCountTest extends RegressionTestCase
{
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;
    use \Modules\Live\Tests\Support\SignsIntoThePanel;
    use DetectsAdminExceptionPanel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLiveSwitch();
        foreach (['f_live__streams', 'live_session_viewers', 'countries', 'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /** @return array{queries:int,cached:int,rows:int} what one request of the list cost, and how many of the seeded streams it shows */
    private function run30(string $query, array $ids): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/admin/live-rooms?' . $query);
        // the translation-version and settings reads are timed caches (10 seconds): a slow run expires them mid-test, so they are counted apart and held to a bound of their own
        $isCache = fn ($q) => (bool) preg_match('/(from|into|update)\s+[`"]?(translation_versions|settings)[`"]?(\s|$)/i', $q['query']);
        $log = DB::getQueryLog();
        $queries = count(array_filter($log, fn ($q) => ! $isCache($q)));
        $cached = count(array_filter($log, $isCache));
        DB::disableQueryLog();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNoAdminExceptionPanel($response, '/admin/live-rooms');
        $body = (string) $response->getContent();

        return ['queries' => $queries, 'cached' => $cached, 'rows' => count(array_filter($ids, fn ($id) => str_contains($body, '/admin/live-rooms/' . $id . '"')))];
    }

    public function test_a_page_of_five_streams_and_a_page_of_thirty_run_the_same_queries_and_the_list_pages_by_thirty(): void
    {
        $country = $this->insertCountry();
        $this->loginAsPlatformAdmin();

        $five = [];
        for ($i = 0; $i < 5; $i++) {
            $five[] = $this->seedStream($country, true, 2)['id'];
        }
        $this->run30('country=' . $country, $five); // warms the caches the page reads once (settings, permissions)
        $small = $this->run30('country=' . $country, $five);

        $thirtyFive = $five;
        for ($i = 0; $i < 30; $i++) {
            $thirtyFive[] = $this->seedStream($country, true, 2)['id'];
        }
        $this->run30('country=' . $country, $thirtyFive); // warms again: the translation-version cache lives 10 seconds and seeding thirty streams takes longer
        $big = $this->run30('country=' . $country, $thirtyFive);
        $second = $this->run30('country=' . $country . '&page=2', $thirtyFive);

        $this->assertSame(5, $small['rows']);
        $this->assertSame(30, $big['rows'], 'a page takes 30 streams');
        $this->assertSame(5, $second['rows'], 'the 5 left are on page 2');
        $this->assertLessThanOrEqual($small['cached'] + 2, $big['cached'], 'the cache reads (settings, translation versions) do not grow with the rows either (5 rows: ' . $small['cached'] . ', 30 rows: ' . $big['cached'] . ')');
        $this->assertSame($small['queries'], $big['queries'], 'the queries of a page do not grow with its rows (5 rows: ' . $small['queries'] . ', 30 rows: ' . $big['queries'] . ')');
    }
}
