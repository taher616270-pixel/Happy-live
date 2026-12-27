<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Mariam 11-21, after ca49f5956c: the agency's other app screens read year / month (and page) off the request as written - the agency page,
 * its details, its history, its stars and heroes, and the target screen's member rows (which read request() while the controller checked
 * the query only). A value that is not one was a TypeError (500) or reached Carbon and the cache key as text. Now each screen checks them
 * with TargetMonth (query and body alike) and answers 422; the values the app sends ("2026 ", " 4": TrimStrings trims them) still answer.
 */
class AgencyMonthParamsAreCheckedTest extends TestCase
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

        $this->agency = DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => 0, 'name' => 'QA Params Agency', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('users')->insertGetId([
            'name' => 'QA Params Owner', 'uid' => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10), 'status' => 1, 'agency_id' => $this->agency,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $owner]);
        Sanctum::actingAs(User::find($owner));
    }

    /** @return array<string, string> each screen, with {id} for the agency */
    private static function screens(): array
    {
        return [
            'the agency page' => '/api/agencies/show?id={id}',
            'its details' => '/api/agencies/details/{id}',
            'its history' => '/api/agencies/history/{id}',
            'its stars' => '/api/agencies/stars/{id}',
            'its heroes' => '/api/agencies/heroes/{id}',
            'the target screen' => '/api/agencies/target-details/{id}',
        ];
    }

    private function url(string $screen, array $query): string
    {
        $base = str_replace('{id}', (string) $this->agency, $screen);

        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query);
    }

    /** @return iterable<string, array{0:string,1:array<string,string>}> */
    public static function notAMonth(): iterable
    {
        $bad = [
            'a year that closes a quote' => ['year' => "2026') OR ('1'='1", 'month' => '4'],
            'a month that is a condition' => ['year' => '2026', 'month' => '1 OR 1=1'],
            'month 13' => ['year' => '2026', 'month' => '13'],
            'a year of letters' => ['year' => 'abcd', 'month' => '4'],
        ];
        foreach (self::screens() as $name => $screen) {
            foreach ($bad as $what => $query) {
                yield "{$name}: {$what}" => [$screen, $query];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notAMonth')]
    public function test_a_year_or_month_that_is_not_one_is_refused(string $screen, array $query): void
    {
        $this->getJson($this->url($screen, $query))->assertStatus(422);
    }

    /** @return iterable<string, array{0:string}> */
    public static function everyScreen(): iterable
    {
        foreach (self::screens() as $name => $screen) {
            yield $name => [$screen];
        }
    }

    /** what the app sends: a trailing / leading space TrimStrings removes, and no month at all */
    #[\PHPUnit\Framework\Attributes\DataProvider('everyScreen')]
    public function test_the_months_the_app_sends_still_answer(string $screen): void
    {
        $this->getJson($this->url($screen, ['year' => '2026 ', 'month' => ' 4']))->assertOk();
        $this->getJson($this->url($screen, []))->assertOk();
    }

    /** @return iterable<string, array{0:string}> */
    public static function pagedScreens(): iterable
    {
        yield 'its stars' => ['/api/agencies/stars/{id}'];
        yield 'its heroes' => ['/api/agencies/heroes/{id}'];
        yield 'the target screen' => ['/api/agencies/target-details/{id}'];
    }

    /** page=1' was a TypeError on the boards and reached the paginator as text on the target screen: refused, a real page answers */
    #[\PHPUnit\Framework\Attributes\DataProvider('pagedScreens')]
    public function test_a_page_that_is_not_one_is_refused(string $screen): void
    {
        $this->getJson($this->url($screen, ['page' => "1'"]))->assertStatus(422);
        $this->getJson($this->url($screen, ['page' => '0']))->assertStatus(422);
        $this->getJson($this->url($screen, ['page' => '2']))->assertOk();
    }

    /** the target screen's member rows read request() - the body too - while the screen checked the query: a body month is checked as well */
    public function test_a_month_in_the_body_of_the_target_screen_is_checked_too(): void
    {
        $this->json('GET', $this->url('/api/agencies/target-details/{id}', []), ['month' => '1 OR 1=1'])->assertStatus(422);
    }

    /** the search by id matches from the id's start; a % or _ in it is a character, not a wildcard */
    public function test_the_search_by_id_takes_percent_and_underscore_as_characters(): void
    {
        $repo = app(\Modules\AgencyApp\Repositories\AgencyRepository::class);

        $this->assertCount(0, $repo->filterAgency('%'), 'a % is no wildcard: no agency id starts with it');
        $this->assertCount(0, $repo->filterAgency('_'), 'nor an _');
        $this->assertTrue($repo->filterAgency((string) $this->agency)->pluck('id')->contains($this->agency), 'the id itself is still found');
    }
}
