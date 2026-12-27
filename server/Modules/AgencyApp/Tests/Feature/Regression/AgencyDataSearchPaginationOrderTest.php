<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Classes\Agencies\AgencyDataSearch;

/**
 * Regression guard for the 2026-09-02 unordered-pagination bug in
 * Modules/AgencyApp/Classes/Agencies/AgencyDataSearch.php: fetchData()
 * (api/v2 history-data-agency, an agency owner's host-earnings report)
 * paginated with no ->orderBy(). The orderBy() calls inside the
 * whereHas()/orWhereHas() closures in getDataQuery() only order the
 * correlated EXISTS sub-query MySQL uses to test the condition — they have
 * no effect on the ordering of the outer `users` row set that gets paged.
 */
class AgencyDataSearchPaginationOrderTest extends AgencyRegressionTestCase
{
    public function test_fetch_data_query_carries_an_explicit_order_by(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $owner->update(['agency_id' => $agencyId]);
        $this->makeUser(['agency_id' => $agencyId]);

        $req = \Illuminate\Http\Request::create('/api/v2/history-data-agency', 'POST', [
            'month' => now()->month, 'year' => now()->year,
        ]);
        $req->setUserResolver(fn () => $owner);

        DB::enableQueryLog();
        (new AgencyDataSearch())->fetchData($req);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $selects = array_filter(
            $log,
            fn ($e) => stripos($e['query'], 'select') === 0
                && stripos($e['query'], 'from `users`') !== false
                && stripos($e['query'], 'limit') !== false
                && !preg_match('/^select count\(\*\) as aggregate from/i', trim($e['query']))
        );
        $this->assertNotEmpty($selects, 'Expected at least one paginated row-fetch select against `users`.');

        foreach ($selects as $entry) {
            $this->assertStringContainsStringIgnoringCase(
                'order by',
                $entry['query'],
                "Row-fetch query must have an explicit ORDER BY:\n{$entry['query']}"
            );
        }
    }
}
