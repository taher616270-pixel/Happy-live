<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Support\TargetMonth;
use Tests\TestCase;

/**
 * Mariam 11-21, after 1.8.25: the agency's other readers of year / month - the host centre (host-reports), the agency search (filter), the
 * month history (history-data-agency, history-agency), the agency card (user-agency-information), a user's salary row and days, and the
 * panel's wallet, report and export screens - read them as written. Each now checks them with TargetMonth: the app's screens answer 422,
 * the panel drops the bad value with a word to the admin, the readers deep under a screen fall back to this month. A screen whose "no month"
 * means something of its own (every month, the open period) keeps it: only a sent value that is not one is refused, and what the app sends
 * ("2026 ", " 4", "", no page) answers as before.
 */
class AgencyMonthReadersAreCheckedTest extends TestCase
{
    use DatabaseTransactions;

    private int $agency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        Cache::flush();
        Cache::put('host_agency', true, 600);
        Cache::put('agencies', true, 600);

        $this->agency = DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => 0, 'name' => 'QA Readers Agency', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('users')->insertGetId([
            'name' => 'QA Readers Owner', 'uid' => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10), 'status' => 1, 'agency_id' => $this->agency,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $owner]);
        Sanctum::actingAs(User::find($owner));
    }

    /** @return array<string, array{0:string,1:string}> the app's screens: method and uri */
    private static function screens(): array
    {
        return [
            'the host centre' => ['POST', '/api/agencies/host-reports'],
            'the agency search' => ['POST', '/api/agencies/filter'],
            'the month history' => ['POST', '/api/agencies/history-data-agency'],
            'the agency history search' => ['POST', '/api/agencies/history-agency'],
            'the agency card' => ['GET', '/api/user-agency-information'],
        ];
    }

    private function ask(string $method, string $uri, array $params): \Illuminate\Testing\TestResponse
    {
        return $method === 'GET'
            ? $this->getJson($uri . ($params === [] ? '' : '?' . http_build_query($params)))
            : $this->postJson($uri, $params);
    }

    /** @return iterable<string, array{0:string,1:string,2:array<string,string>}> */
    public static function notAMonth(): iterable
    {
        $bad = [
            'a year that closes a quote' => ['year' => "2026') OR ('1'='1", 'month' => '4'],
            'a month that is a condition' => ['year' => '2026', 'month' => '1 OR 1=1'],
            'month 13' => ['year' => '2026', 'month' => '13'],
            'a year of letters' => ['year' => 'abcd', 'month' => '4'],
        ];
        foreach (self::screens() as $name => [$method, $uri]) {
            foreach ($bad as $what => $params) {
                yield "{$name}: {$what}" => [$method, $uri, $params];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notAMonth')]
    public function test_a_year_or_month_that_is_not_one_is_refused(string $method, string $uri, array $params): void
    {
        $this->ask($method, $uri, $params)->assertStatus(422);
    }

    /** @return iterable<string, array{0:string,1:string}> */
    public static function everyScreen(): iterable
    {
        foreach (self::screens() as $name => $screen) {
            yield $name => $screen;
        }
    }

    /** what the app sends: a space TrimStrings removes, an empty value the request makes null, and no month at all */
    #[\PHPUnit\Framework\Attributes\DataProvider('everyScreen')]
    public function test_the_months_the_app_sends_still_answer(string $method, string $uri): void
    {
        foreach ([['year' => '2026 ', 'month' => ' 4'], ['year' => '', 'month' => ''], []] as $params) {
            $status = $this->ask($method, $uri, $params)->status();
            $this->assertContains($status, [200, 400], "answered as before (400 is a screen's own refusal of this caller, not of the month): " . json_encode($params) . ' -> ' . $status);
        }
    }

    /** the two month histories page their rows: page=1' and 0 are refused, page 2 answers */
    public function test_a_page_that_is_not_one_is_refused_on_the_month_histories(): void
    {
        foreach (['/api/agencies/history-data-agency', '/api/agencies/history-agency'] as $uri) {
            $this->postJson($uri, ['page' => "1'"])->assertStatus(422);
            $this->postJson($uri, ['page' => '0'])->assertStatus(422);
            $this->assertNotSame(422, $this->postJson($uri, ['page' => '2'])->status());
        }
    }

    /** the search by name takes % and _ as characters */
    public function test_the_search_by_name_takes_percent_and_underscore_as_characters(): void
    {
        $repo = app(\Modules\AgencyApp\Repositories\AgencyRepository::class);

        $this->assertFalse($repo->getAgencyByFilter('_')->pluck('id')->contains($this->agency), 'an _ is no wildcard: the name has none');
        $this->assertFalse($repo->getAgencyByFilter('%')->pluck('id')->contains($this->agency));
        $this->assertTrue($repo->getAgencyByFilter('QA Readers')->pluck('id')->contains($this->agency), 'the name itself is still found');
    }

    /** the readers deep under a screen (a user's salary row, his days) read a checked month, this month's when it is not one */
    public function test_a_reader_under_a_screen_falls_back_to_this_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 21, 12));
        try {
            app()->instance('request', Request::create('/x', 'GET', ['year' => "2026') OR ('1'='1", 'month' => '4']));
            $this->assertSame([2026, 11], TargetMonth::ofRequestOrNow());
            app()->instance('request', Request::create('/x', 'GET', ['year' => '2025', 'month' => '03']));
            $this->assertSame([2025, 3], TargetMonth::ofRequestOrNow());
        } finally {
            Carbon::setTestNow();
        }
    }

    /** the panel: a bad value is dropped from the request (every request('month') below sees none) and the admin is told; a real one stays */
    public function test_the_panel_drops_a_month_that_is_not_one(): void
    {
        $bad = Request::create('/admin/x', 'GET', ['year' => '2026', 'month' => '1 OR 1=1']);
        $this->assertFalse(TargetMonth::panelFilter($bad));
        // gone, not null: a reader's own default is read, and the key is not there (Mariam's review of 1.8.27)
        $this->assertSame(7, $bad->input('month', 7));
        $this->assertFalse($bad->has('month'));
        $this->assertArrayNotHasKey('month', $bad->query->all());
        $this->assertSame('2026', $bad->input('year'), 'a real year stays: only the bad month is dropped (1.8.27)');

        // a form or JSON body is dropped the same, and a month in the query string of a POST too
        $form = Request::create('/admin/x?month=13', 'POST', ['month' => '13', 'year' => 'abcd']);
        $this->assertFalse(TargetMonth::panelFilter($form));
        $this->assertSame(7, $form->input('month', 7));
        $this->assertNull($form->query('month'));
        $this->assertSame(2025, $form->input('year', 2025));
        $json = Request::create('/admin/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['month' => ['x'], 'year' => '2026']));
        $this->assertFalse(TargetMonth::panelFilter($json));
        $this->assertSame(7, $json->input('month', 7));
        $this->assertFalse($json->has('month'));
        $this->assertSame('2026', $json->input('year'));

        $good = Request::create('/admin/x', 'GET', ['year' => '2026', 'month' => '04']);
        $this->assertTrue(TargetMonth::panelFilter($good));
        $this->assertSame('04', $good->input('month'), 'a real month is left as the screen reads it');

        $none = Request::create('/admin/x', 'GET', []);
        $this->assertTrue(TargetMonth::panelFilter($none), 'no month is every month on these screens');
    }

    /** the agency search's keyword is text: keyword[] is refused, not a 500 (Mariam's review of 1.8.27) */
    public function test_the_agency_search_refuses_a_keyword_that_is_not_text(): void
    {
        $this->postJson('/api/agencies/filter', ['keyword' => ['a'], 'year' => '2026', 'month' => '4'])->assertStatus(422);
        $this->postJson('/api/agencies/filter', ['keyword' => ['a' => ['b']]])->assertStatus(422);
        $this->postJson('/api/agencies/filter', ['keyword' => 'QA Readers', 'year' => '2026', 'month' => '4'])->assertOk();
        $this->postJson('/api/agencies/filter', ['keyword' => $this->agency])->assertOk();
    }

    /**
     * an agency's id in the app's routes is a number as the app writes it: 011, 11.0 and 11x are no route (they built cache keys of their
     * own that clearAgencyCache never forgets)
     */
    public function test_an_agency_id_in_the_route_is_a_plain_number(): void
    {
        foreach (['details', 'admins', 'target-details', 'stars', 'heroes', 'history'] as $route) {
            foreach (["0{$this->agency}", "{$this->agency}.0", "{$this->agency}x", '0'] as $id) {
                $this->getJson("/api/agencies/{$route}/{$id}?year=2026&month=4")->assertNotFound();
            }
            $this->assertNotSame(404, $this->getJson("/api/agencies/{$route}/{$this->agency}?year=2026&month=4")->status(), "{$route}: the id itself still answers");
        }
        $this->assertFalse(Cache::has("agency_details_v2_0{$this->agency}_2026_4"));
    }

    /** the panel's two JSON cells answer 422, not a 500 */
    public function test_the_panel_json_cells_refuse_a_month_that_is_not_one(): void
    {
        $report = app(\Modules\AgencyApp\Http\Controllers\Admin\ReportController::class);

        $this->assertSame(422, $report->expenses(Request::create('/x', 'GET', ['id' => 1, 'month' => '13']))->getStatusCode());
        $this->assertSame(422, $report->momentsReels(Request::create('/x', 'GET', ['user_id' => 1, 'year' => 'abcd']))->getStatusCode());
        $this->assertSame(200, $report->expenses(Request::create('/x', 'GET', ['id' => 0, 'month' => '4', 'year' => '2026']))->getStatusCode());
    }
}
