<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Exports\AgencyCharge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Modules\AgencyApp\Exports\AgencyCharge built `->when(filters)->where(received)->orWhere(sent)`: SQL reads that as `(filters AND received) OR sent`, so
 * the export's receiver/sender filters narrowed what the agency RECEIVED and let every row it SENT through, whatever the filter said.
 * The two sides are one group now, and the filters apply to both. The export is still the agency's own rows only.
 */
class AgencyChargeExportFiltersApplyToEveryRowTest extends RegressionTestCase
{
    private const AGENCY = 974001;
    private const OTHER = 974002;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::AGENCY, self::OTHER] as $id) {
            DB::table('agencies')->insert(['id' => $id, 'name' => 'QA-AX-' . $id, 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $row = fn (int $id, string $chargerType, int $chargerId, string $userType, int $userId, string $amount) => DB::table('charges')->insert([
            'id' => $id, 'charger_id' => $chargerId, 'charger_type' => $chargerType, 'user_id' => $userId, 'user_type' => $userType, 'amount' => $amount,
            'amount_type' => 1, 'usd' => 1, 'created_at' => '2026-09-01 10:00:00', 'updated_at' => '2026-09-01 10:00:00',
        ]);
        $row(979901, 'user', 971, 'agency', self::AGENCY, '5901');              // received from user 971
        $row(979902, 'user', 972, 'agency', self::AGENCY, '5902');              // received from user 972
        $row(979903, 'agency', self::AGENCY, 'user', 971, '5903');              // sent to user 971
        $row(979904, 'agency', self::AGENCY, 'user', 972, '5904');              // sent to user 972
        $row(979905, 'agency', self::AGENCY, 'agency', self::OTHER, '5905');    // sent to another agency
        $row(979906, 'user', 971, 'agency', self::OTHER, '5906');               // another agency's row, same user
        $row(979907, 'agency', self::OTHER, 'user', 971, '5907');               // another agency's row, same user
        $row(979908, 'user', self::AGENCY, 'user', 971, '5908');                // a USER whose id equals the agency's: the id spaces overlap
        $row(979909, 'user', 972, 'user', self::AGENCY, '5909');                // and one that received from user 972
    }

    /** @return list<int> the charge ids the export lists, under these request filters */
    private function exported(array $filters): array
    {
        $this->app->instance('request', Request::create('/export', 'GET', $filters));

        return (new AgencyCharge(self::AGENCY))->view()->getData()['charges']->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function test_without_filters_it_is_the_agencys_own_rows_on_both_sides(): void
    {
        $this->assertSame([979901, 979902, 979903, 979904, 979905], $this->exported([]));
    }

    public function test_a_receiver_filter_narrows_the_sent_rows_too(): void
    {
        // receiver_id filters user_id: only the row the agency sent TO user 971 qualifies - never what it received, never a row it sent elsewhere
        $this->assertSame([979903], $this->exported(['receiver_id' => 971]));
    }

    public function test_a_sender_filter_applies_to_both_sides(): void
    {
        $this->assertSame([979901], $this->exported(['sender_type' => 'user', 'sender_id' => 971]));
    }

    public function test_a_type_filter_applies_to_both_sides(): void
    {
        $this->assertSame([979905], $this->exported(['receiver_type' => 'agency', 'sender_type' => 'agency']), 'only the agency-to-agency row of the agency');
        $this->assertSame([979903, 979904], $this->exported(['receiver_type' => 'user']));
    }

    public function test_a_filter_that_matches_nothing_of_the_agency_lists_nothing_of_anybody(): void
    {
        $this->assertSame([], $this->exported(['receiver_id' => 999999]), 'the old shape still listed every row the agency sent');
        $this->assertSame([], $this->exported(['sender_id' => 999999]));
    }

    public function test_a_user_with_the_agencys_number_is_not_the_agency(): void
    {
        foreach ([[], ['receiver_id' => 971], ['sender_id' => self::AGENCY], ['receiver_type' => 'user']] as $filters) {
            $this->assertSame([], array_values(array_intersect($this->exported($filters), [979908, 979909])), json_encode($filters));
        }
    }

    public function test_it_never_lists_another_agencys_rows(): void
    {
        foreach ([[], ['receiver_id' => 971], ['sender_id' => 971], ['receiver_type' => 'user'], ['receiver_type' => 'agency']] as $filters) {
            $this->assertSame([], array_values(array_intersect($this->exported($filters), [979906, 979907, 979908, 979909])), json_encode($filters));
        }
    }
}
