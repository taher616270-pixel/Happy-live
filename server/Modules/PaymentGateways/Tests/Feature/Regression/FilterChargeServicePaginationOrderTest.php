<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\PaymentGateways\Services\FilterChargeService;
use Illuminate\Support\Facades\DB;

/**
 * Regression guard for the 2026-09-02 unordered-pagination bug in
 * Modules/PaymentGateways/Services/FilterChargeService.php: every branch (users/agencies/
 * shippingAgencies/admins) called ->paginate() with no ->orderBy(). This
 * class backs the "who am I charging" select2 search (api/v1 charges, GET
 * /api/v1/... ?type=user|host_agency|agency|dash&q=...&page=...) — an admin
 * types a name, pages through matches and picks a row. Without a stable
 * order MySQL can return a different row set per call, so a row can drift
 * to another page or vanish, and the admin can charge the wrong account.
 *
 * bd() is exercised only via static source inspection: it filters on
 * `id_bd`, a column that does not exist on `users` (the codebase has no
 * other reference to it) — a pre-existing, unrelated defect left untouched
 * here; running it would throw an SQL error that has nothing to do with
 * ordering.
 */
class FilterChargeServicePaginationOrderTest extends AgencyRegressionTestCase
{
    private function service(int $perPage = 10, int $page = 1): FilterChargeService
    {
        return new FilterChargeService($perPage, $page);
    }

    private function assertRowFetchQueriesAreOrdered(array $log): void
    {
        $selects = array_filter($log, fn ($e) => stripos($e['query'], 'select') === 0);
        $this->assertNotEmpty($selects, 'Expected at least one select query.');

        foreach ($selects as $entry) {
            if (preg_match('/^select count\(\*\) as `?aggregate`? from/i', trim($entry['query']))) {
                continue; // paginate()'s count sub-query carries no ORDER BY by design
            }
            if (preg_match('/^select \* from `?app_features`? where `?slug`? = \? limit 1$/i', trim($entry['query']))) {
                continue; // the switch of the feature, read by the framework: not a row fetch of the screen
            }
            $this->assertStringContainsStringIgnoringCase(
                'order by',
                $entry['query'],
                "Row-fetch query must have an explicit ORDER BY:\n{$entry['query']}"
            );
        }
    }

    public function test_users_query_carries_an_explicit_order_by(): void
    {
        $this->makeUser(['name' => 'QA-FCS-User-' . uniqid()]);

        DB::enableQueryLog();
        $this->service()->users('');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertRowFetchQueriesAreOrdered($log);
    }

    public function test_agencies_query_carries_an_explicit_order_by(): void
    {
        $this->insertAgency(['type' => 1]);

        DB::enableQueryLog();
        $this->service()->agencies('');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertRowFetchQueriesAreOrdered($log);
    }

    public function test_shipping_agencies_query_carries_an_explicit_order_by(): void
    {
        $this->insertAgency(['type' => 2]);

        DB::enableQueryLog();
        $this->service()->shippingAgencies('');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertRowFetchQueriesAreOrdered($log);
    }

    public function test_admins_query_carries_an_explicit_order_by(): void
    {
        DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcs-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-FCS-Admin', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::enableQueryLog();
        $this->service()->admins('');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertRowFetchQueriesAreOrdered($log);
    }

    public function test_pagination_is_stable_and_partitions_without_overlap(): void
    {
        // '' matches every row (the where() is a like '%%'), so the table can
        // carry unrelated pre-existing rows too — the assertions below only
        // require that pages don't overlap/drift, not that pages 1-2 alone
        // hold exactly these 15 rows.
        $users = collect(range(1, 15))->map(fn () => $this->makeUser(['name' => 'QA-FCS-Stable-' . uniqid()]));
        $expectedIds = $users->pluck('id')->sort()->values()->all();

        $idsOf = fn ($paginator) => array_map('intval', $paginator->pluck('id')->all());

        $page1First = $idsOf($this->service(10, 1)->users(''));
        $page2First = $idsOf($this->service(10, 2)->users(''));
        $page1Second = $idsOf($this->service(10, 1)->users(''));
        $page2Second = $idsOf($this->service(10, 2)->users(''));

        $this->assertSame($page1First, $page1Second, 'Page 1 must return the same rows, in the same order, on every call.');
        $this->assertSame($page2First, $page2Second, 'Page 2 must return the same rows, in the same order, on every call.');

        $overlap = array_intersect($page1First, $page2First);
        $this->assertEmpty($overlap, 'No row may appear on two different pages: ' . implode(',', $overlap));

        $total = $this->service()->users('')->total();
        $lastPage = (int) ceil($total / 10);
        $allIds = [];
        for ($p = 1; $p <= $lastPage; $p++) {
            $allIds = array_merge($allIds, $idsOf($this->service(10, $p)->users('')));
        }
        $seenCounts = array_count_values($allIds);
        foreach ($expectedIds as $id) {
            $this->assertSame(1, $seenCounts[$id] ?? 0, "Row {$id} must appear exactly once across all pages, not " . ($seenCounts[$id] ?? 0) . " times.");
        }
    }

    /**
     * bd() shares the exact ->select(...)->orderBy('id')->paginate(...) shape
     * as users(), but its where('id_bd', 1) hits a column that doesn't exist
     * in this schema — a separate, pre-existing bug. Assert the fix textually
     * instead of executing it.
     */
    public function test_bd_method_source_has_order_by_before_paginate(): void
    {
        $source = file_get_contents(base_path('Modules/PaymentGateways/Services/FilterChargeService.php'));
        $this->assertMatchesRegularExpression(
            '/function bd\(.*?orderBy\([\'"]id[\'"]\)\s*\n\s*->paginate\(/s',
            $source,
            'bd() must carry ->orderBy(\'id\') immediately before ->paginate().'
        );
    }
}
