<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\GiftSummaryTabs;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * backend issue #442 (owner's decision): /admin/gift-summary is served from a
 * 5-minute cache, and a notice above it says so, in the six panel languages, with the time of
 * the last refresh. The cache key must carry every filter and the range: two different filters
 * must never read each other's numbers.
 */
class GiftSummaryCacheTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    private const TAB = 'test_place';

    private int $placeId;

    private string $placeName;

    /** @var array<int, string> the names of the test places, by id: the tab below reads them (a place of the test, not a table) */
    private array $names = [];

    protected function setUp(): void
    {
        parent::setUp();
        // a fresh install leaves these switches closed and the panel refuses their screens then; these tests are about the open features
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        Carbon::setTestNow('2026-03-10 09:07:00');

        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-442c-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 442 cache',
            'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($id), 'admin');

        // a place of the test's own: the tab groups the ledger by the place column and draws the card from the names above
        GiftSummaryTabs::register(self::TAB, 'test', [
            'label' => fn (): string => 'Test places',
            'order' => 5,
            'model' => fn ($query) => $query->select(LedgerNames::PLACE_COLUMN, DB::raw('SUM(giftPrice) as total'))
                ->whereIn(LedgerNames::PLACE_COLUMN, array_keys($this->names))
                ->groupBy(LedgerNames::PLACE_COLUMN)
                ->orderBy(LedgerNames::PLACE_COLUMN),
            'card' => fn ($row): string => GiftSummaryTabs::entityDisplay($row->{LedgerNames::PLACE_COLUMN}, $this->names[$row->{LedgerNames::PLACE_COLUMN}] ?? '', null, 'icon-agency.jpg', '#'),
        ]);

        $this->placeName = 'QA442-cache-place-' . uniqid();
        $this->placeId = $this->place($this->placeName);
        // gifts on three days of March: 100 on the 1st, 20 on the 5th, 3 on the 9th
        foreach (['2026-03-01 12:00:00' => 100, '2026-03-05 12:00:00' => 20, '2026-03-09 12:00:00' => 3] as $at => $price) {
            $this->gift($this->placeId, $price, $at);
        }
    }

    private function place(string $name): int
    {
        do {
            $id = random_int(800_000_000, 900_000_000);
        } while (isset($this->names[$id]));
        $this->names[$id] = $name;

        return $id;
    }

    private function gift(int $placeId, int $price, string $at): void
    {
        $this->fillRow('gift_logs', [LedgerNames::PLACE_COLUMN => $placeId, 'giftPrice' => $price, 'created_at' => $at]);
    }

    protected function tearDown(): void
    {
        GiftSummaryTabs::forget(self::TAB);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function page(string $query = ''): string
    {
        return $this->get('/admin/gift-summary?filter=' . self::TAB . $query)->assertOk()->getContent();
    }

    /** The diamonds cell of OUR place's row (other places may exist in the database). */
    private function totalShown(string $html): ?int
    {
        $row = strstr($html, $this->placeName);
        if ($row === false) {
            return null;
        }
        preg_match('/<span>([\d,]+)<\/span>/', $row, $m);

        return isset($m[1]) ? (int) str_replace(',', '', $m[1]) : null;
    }

    public function test_the_notice_is_on_the_page_in_each_of_the_two_languages_with_the_time_of_the_refresh(): void
    {
        $expected = [
            'en' => 'Numbers refresh every 5 minutes · Last update: 09:07',
            'ar' => 'تُحدَّث الأرقام كل 5 دقيقة · آخر تحديث: 09:07',
        ];

        foreach ($expected as $locale => $text) {
            Cache::flush();
            Cache::put('host_agency', 1);
            $html = $this->withHeader('X-Locale', $locale)->get('/admin/gift-summary?filter=' . self::TAB)->assertOk()->getContent();
            $this->assertStringContainsString('<html lang="' . $locale . '"', $html, "the page was not rendered in {$locale}");

            $this->assertStringContainsString('gift-summary-refresh-notice', $html, $locale);
            $this->assertStringContainsString($text, $html, "the notice in {$locale}");
        }
    }

    public function test_the_notice_keeps_the_time_of_the_refresh_while_the_cache_serves_and_moves_on_after_five_minutes(): void
    {
        app()->setLocale('en');
        $this->assertStringContainsString('Last update: 09:07', $this->page());

        Carbon::setTestNow('2026-03-10 09:11:30');   // 4.5 minutes later: still the same numbers, still "09:07"
        $this->assertStringContainsString('Last update: 09:07', $this->page());

        Carbon::setTestNow('2026-03-10 09:12:30');   // 5.5 minutes later: recomputed
        $this->assertStringContainsString('Last update: 09:12', $this->page());
    }

    public function test_the_numbers_are_served_from_the_cache_for_five_minutes_and_fresh_after(): void
    {
        $this->assertSame(123, $this->totalShown($this->page()));

        $this->gift($this->placeId, 1000, '2026-03-09 13:00:00');

        Carbon::setTestNow('2026-03-10 09:11:00');
        $this->assertSame(123, $this->totalShown($this->page()), 'inside the five minutes the cached total is served');

        Carbon::setTestNow('2026-03-10 09:13:00');
        $this->assertSame(1123, $this->totalShown($this->page()), 'after the five minutes the page counts again');
    }

    public function test_two_different_date_ranges_never_share_a_cached_answer(): void
    {
        $all = $this->totalShown($this->page());
        $early = $this->totalShown($this->page('&from_date=2026-03-01 00:00:00&to_date=2026-03-02 00:00:00'));
        $late = $this->totalShown($this->page('&from_date=2026-03-05 00:00:00'));

        $this->assertSame(123, $all);
        $this->assertSame(100, $early, 'the 1st only');
        $this->assertSame(23, $late, 'the 5th and the 9th');

        // and each is still its own answer when asked again from the cache
        $this->assertSame(100, $this->totalShown($this->page('&from_date=2026-03-01 00:00:00&to_date=2026-03-02 00:00:00')));
        $this->assertSame(123, $this->totalShown($this->page()));
    }

    public function test_the_same_shape_of_range_with_other_dates_is_another_answer(): void
    {
        // identical SQL text, different bindings: only the bindings tell these apart
        $first = $this->totalShown($this->page('&from_date=2026-03-01 00:00:00&to_date=2026-03-02 00:00:00'));
        $second = $this->totalShown($this->page('&from_date=2026-03-05 00:00:00&to_date=2026-03-06 00:00:00'));
        $third = $this->totalShown($this->page('&from_date=2026-03-09 00:00:00&to_date=2026-03-10 00:00:00'));

        $this->assertSame([100, 20, 3], [$first, $second, $third]);
    }

    public function test_each_page_has_its_own_refresh_time(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->gift($this->place(sprintf('QA442-stamp-%02d', $i)), 500 + $i, '2026-03-09 10:00:00');
        }
        app()->setLocale('en');

        $this->assertStringContainsString('Last update: 09:07', $this->page('&per_page=5&page=1'));

        Carbon::setTestNow('2026-03-10 09:10:00');
        $this->assertStringContainsString('Last update: 09:10', $this->page('&per_page=5&page=2'), 'page 2 is computed now, whatever page 1 did');

        Carbon::setTestNow('2026-03-10 09:10:30');
        $this->assertStringContainsString('Last update: 09:07', $this->page('&per_page=5&page=1'), 'page 1 keeps its own time');
        $this->assertStringContainsString('Last update: 09:10', $this->page('&per_page=5&page=2'));
    }

    public function test_a_cache_that_is_down_costs_the_page_its_speed_not_its_answer(): void
    {
        // every other cache user (permissions, menus, flags) keeps working; only this feature's keys fail
        Cache::swap(new class(Cache::getStore()) extends \Illuminate\Cache\Repository {
            public function get($key, $default = null): mixed
            {
                if (str_starts_with((string) $key, 'giftsummary:')) {
                    throw new \RuntimeException('cache down');
                }

                return parent::get($key, $default);
            }

            public function put($key, $value, $ttl = null): bool
            {
                if (str_starts_with((string) $key, 'giftsummary:')) {
                    throw new \RuntimeException('cache down');
                }

                return parent::put($key, $value, $ttl);
            }
        });
        Cache::put('host_agency', 1);

        $html = $this->get('/admin/gift-summary?filter=' . self::TAB)->assertOk()->getContent();

        $this->assertSame(123, $this->totalShown($html), 'the page counted the gifts itself');
        $this->assertStringContainsString('gift-summary-refresh-notice', $html);
    }

    public function test_the_key_changes_with_each_thing_that_changes_the_answer(): void
    {
        $base = \Modules\Gifts\Support\GiftSummaryCache::key('page', 'select 1', ['a'], ['page' => 1]);

        $this->assertSame($base, \Modules\Gifts\Support\GiftSummaryCache::key('page', 'select 1', ['a'], ['page' => 1]));
        $this->assertNotSame($base, \Modules\Gifts\Support\GiftSummaryCache::key('page', 'select 2', ['a'], ['page' => 1]), 'sql');
        $this->assertNotSame($base, \Modules\Gifts\Support\GiftSummaryCache::key('page', 'select 1', ['b'], ['page' => 1]), 'bindings');
        $this->assertNotSame($base, \Modules\Gifts\Support\GiftSummaryCache::key('page', 'select 1', ['a'], ['page' => 2]), 'extra');
        $this->assertNotSame($base, \Modules\Gifts\Support\GiftSummaryCache::key('visitors', 'select 1', ['a'], ['page' => 1]), 'part');
    }

    public function test_the_agencies_tab_and_the_users_without_agency_tab_never_share_an_entry(): void
    {
        $agencyId = $this->fillRow('agencies', ['name' => 'QA442-tab-agency', 'type' => 1, 'is_frozen' => 0, 'coins' => 0]);
        $receiver = $this->fillRow('users', ['name' => 'QA442-tab-receiver', 'agency_id' => 0]);
        $this->fillRow('gift_logs', ['agency_id' => $agencyId, 'receiver_id' => $receiver, 'giftPrice' => 11, 'created_at' => '2026-03-08 10:00:00']);
        $this->fillRow('gift_logs', ['agency_id' => null, 'receiver_id' => $receiver, 'giftPrice' => 13, 'created_at' => '2026-03-08 11:00:00']);

        $agencies = $this->get('/admin/gift-summary?filter=agencies')->assertOk()->getContent();
        $noAgency = $this->get('/admin/gift-summary?filter=users_no_agency')->assertOk()->getContent();
        $agenciesAgain = $this->get('/admin/gift-summary?filter=agencies')->assertOk()->getContent();

        $this->assertStringContainsString('QA442-tab-agency', $agencies);
        $this->assertStringNotContainsString('QA442-tab-receiver', $agencies);
        $this->assertStringContainsString('QA442-tab-receiver', $noAgency);
        $this->assertStringNotContainsString('QA442-tab-agency', $noAgency);
        $this->assertStringContainsString('QA442-tab-agency', $agenciesAgain);
    }

    public function test_two_different_tabs_never_share_a_cached_answer(): void
    {
        $places = $this->get('/admin/gift-summary?filter=' . self::TAB)->assertOk()->getContent();
        $agencies = $this->get('/admin/gift-summary?filter=agencies')->assertOk()->getContent();
        $places2 = $this->get('/admin/gift-summary?filter=' . self::TAB)->assertOk()->getContent();

        $this->assertStringContainsString($this->placeName, $places);
        $this->assertStringNotContainsString($this->placeName, $agencies, 'the agencies tab must not be answered from the places tab\'s entry');
        $this->assertStringContainsString($this->placeName, $places2);
    }

    public function test_a_different_page_size_is_a_different_entry(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->gift($this->place('QA442-page-' . $i . '-' . uniqid()), 7 + $i, '2026-03-09 10:00:00');
        }

        $small = substr_count($this->page('&per_page=10'), 'QA442-page-');
        $large = substr_count($this->page('&per_page=100'), 'QA442-page-');
        $smallAgain = substr_count($this->page('&per_page=10'), 'QA442-page-');

        $this->assertLessThan($large, $small);
        $this->assertSame($small, $smallAgain);
    }
}
