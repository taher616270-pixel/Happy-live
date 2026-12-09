<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/agencies/target-details/{id}?year=&month= (11-21): the two values went into a raw SQL string as the request wrote them
 * (UserEarningsRepository::newUserSalary, `CONCAT('$year', LPAD('$month', ...))`) - an agency manager could write SQL into his query
 * string. Now a year is a four-digit whole number and a month 1 to 12, or the request is refused with 422 before any query; the month
 * reaches the database as a bound value, and the cache key is built of the checked numbers.
 */
class TargetDetailsMonthIsNeverSqlTest extends TestCase
{
    use DatabaseTransactions;

    private int $agency;
    private int $owner;

    /** @var list<string> every statement and its bindings, as the database got them */
    private array $sql = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        Cache::put('host_agency', true, 600);
        Cache::put('agencies', true, 600);

        $this->agency = DB::table('agencies')->insertGetId(['type' => 1, 'owner_id' => 0, 'name' => 'QA Month Agency', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->owner = DB::table('users')->insertGetId([
            'name' => 'QA Month Owner', 'uid' => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10), 'status' => 1, 'agency_id' => $this->agency,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $this->owner]);
        foreach ([[2026, 3, 5], [2026, 4, 10], [2025, 12, 7]] as [$year, $month, $usd]) {
            DB::table('user_target_earnings')->insert([
                'user_id' => $this->owner, 'month' => $month, 'year' => $year, 'user_agency_id' => $this->agency, 'hours' => '0/0', 'days' => '0/0',
                'earning_usd' => $usd, 'cut_amount' => 0, 'diamond' => '0 / 0', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Sanctum::actingAs(User::find($this->owner));

        DB::listen(function ($query) {
            $this->sql[] = $query->sql . ' | ' . json_encode($query->bindings);
        });
    }

    /** @return iterable<string, array{0:string}> */
    public static function writtenSql(): iterable
    {
        yield 'a year that closes the quote' => ["year=2026') OR ('1'='1&month=4"];
        yield 'a month that is a condition' => ['year=2026&month=1 OR 1=1'];
        yield 'a month that is not one' => ['year=2026&month=13'];
        yield 'a year of five digits' => ['year=20260&month=4'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('writtenSql')]
    public function test_a_year_or_month_that_is_not_one_is_refused_and_reaches_no_query(string $query): void
    {
        $this->sql = [];

        $this->getJson("/api/agencies/target-details/{$this->agency}?" . str_replace(' ', '%20', $query))->assertStatus(422);

        foreach ($this->sql as $statement) {
            $this->assertStringNotContainsString("'1'='1", $statement, 'the request\'s text reached the database');
            $this->assertStringNotContainsString('1 OR 1=1', $statement);
            $this->assertStringNotContainsString('user_target_earnings', $statement, 'no earnings read is built for a refused month');
        }
    }

    public function test_a_real_month_answers_as_before_with_the_month_bound(): void
    {
        $this->sql = [];

        $data = $this->getJson("/api/agencies/target-details/{$this->agency}?year=2026&month=4")->assertOk()->json('data');

        $this->assertSame(12, (int) $data['target'], 'every month of his but April 2026: 5 + 7');
        $read = array_values(array_filter($this->sql, fn (string $s) => str_contains($s, "LPAD(month, 2, '0')) != ?")));
        $this->assertNotEmpty($read, 'the other months are read with the month as a bound value');
        $this->assertStringContainsString('"202604"', $read[0]);
    }
}
