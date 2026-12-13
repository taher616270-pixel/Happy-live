<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Domain\AgencyService;
use Tests\TestCase;

/**
 * The agency history page (history-agency) answered a past month from the `history` table, which nothing writes: the list was always empty.
 * A past month is the closed earnings rows of that month now (the diamonds each member achieved in it), biggest first.
 */
final class AgencyPastMonthHistoryReadsTheClosedEarningsRowsTest extends TestCase
{
    use DatabaseTransactions;

    private function member(string $name): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => $name, 'uid' => (string) random_int(10000000, 99999999), 'phone' => '+1999' . random_int(1000000, 9999999),
            'email' => uniqid() . '@example.test', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(int $agencyId, int $userId, int $month, int $year, int $diamonds, float $usd = 0): void
    {
        DB::table('user_target_earnings')->insert([
            'user_id' => $userId, 'user_agency_id' => $agencyId, 'month' => $month, 'year' => $year, 'achieved_diamond' => $diamonds, 'earning_usd' => $usd, 'agency_earning_usd' => $usd,
            'period_type' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_past_month_lists_the_members_who_earned_in_it_with_their_diamonds_biggest_first(): void
    {
        $agencyId = 987001;
        $small = $this->member('QA small');
        $big = $this->member('QA big');
        $other = $this->member('QA other agency');
        $this->row($agencyId, $small, 1, 2020, 100);
        $this->row($agencyId, $big, 1, 2020, 900);
        $this->row($agencyId, $big, 2, 2020, 5);        // another month of the same member
        $this->row(987002, $other, 1, 2020, 777);        // another agency

        $answer = app(AgencyService::class)->historySearch($agencyId, new Request(['month' => 1, 'year' => 2020]));

        $this->assertSame(1000, (int) $answer['sum'], 'the diamonds of that month and that agency only');
        $ids = collect($answer['users']->resource->items())->map(fn ($u) => $u->id)->all();
        $this->assertSame([$big, $small], $ids, 'biggest first, no other agency, no other month');
    }

    public function test_a_member_with_two_closed_rows_in_the_month_is_one_line_with_the_sum(): void
    {
        $agencyId = 987011;
        $member = $this->member('QA two windows');
        $this->row($agencyId, $member, 1, 2020, 100);
        $this->row($agencyId, $member, 1, 2020, 900);

        $answer = app(AgencyService::class)->historySearch($agencyId, new Request(['month' => 1, 'year' => 2020]));

        $items = collect($answer['users']->resource->items());
        $this->assertCount(1, $items, 'one line for the member');
        $this->assertSame(1000, (int) $items->first()->monthly_diamond_received);
        $this->assertSame(1000, (int) $answer['sum'], 'the total is the sum of the list');
    }

    public function test_the_total_is_the_sum_of_the_listed_members_a_deleted_member_is_in_neither(): void
    {
        $agencyId = 987021;
        $kept = $this->member('QA kept');
        $this->row($agencyId, $kept, 1, 2020, 300);
        $this->row($agencyId, 999999991, 1, 2020, 50000);   // a user that no longer exists

        $answer = app(AgencyService::class)->historySearch($agencyId, new Request(['month' => 1, 'year' => 2020]));

        $this->assertSame(300, (int) $answer['sum']);
        $this->assertCount(1, $answer['users']->resource->items());
    }

    public function test_a_member_without_an_agency_gets_an_empty_list_not_the_rows_of_nobody(): void
    {
        $someone = $this->member('QA was agency-less at the close');
        $this->row(0, $someone, 1, 2020, 400, 55.5);

        foreach ([0, -1] as $agencyId) {
            $answer = app(AgencyService::class)->historySearch($agencyId, new Request(['month' => 1, 'year' => 2020]));
            $this->assertSame(0, (int) $answer['sum']);
            $this->assertSame(0, (int) $answer['sum_usd'], 'no dollars of the people with no agency');
            $this->assertSame(0, (int) $answer['Total_owner_usd']);
            $this->assertCount(0, $answer['users']->resource->items());
        }
    }

    public function test_the_history_table_is_not_read_any_more(): void
    {
        // AgencyService is the class and its traits since the agencies split, card 8
        foreach (glob(base_path('Modules/AgencyApp/Services/Domain/Agency*.php')) as $file) {
            $this->assertStringNotContainsString('HistoryRepository', (string) file_get_contents($file), basename($file));
        }
    }
}
