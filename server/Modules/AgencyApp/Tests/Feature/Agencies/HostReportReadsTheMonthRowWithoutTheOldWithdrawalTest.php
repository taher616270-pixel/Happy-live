<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Classes\Agencies\AgencyDataSearch;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The agency owner's host report (api/v2 history-data-agency, AgencyHostReportResource) shows each host's earnings and diamonds of the month from
 * his earnings row: the relation `userSalary` and the attribute `month_diamond`. The old salary withdrawal add-on used to register both (under
 * the owner 'agencies'); it is removed (owner 11-13), so the agencies feature registers them itself. Without that, the report answered
 * total_used 0 and diamonds null for every host, silently.
 */
final class HostReportReadsTheMonthRowWithoutTheOldWithdrawalTest extends AgencyRegressionTestCase
{
    protected function requiredTables(): array
    {
        return ['users', 'agencies', 'user_target_earnings'];
    }

    public function test_the_report_shows_the_hosts_earnings_and_diamonds_of_the_month(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $owner->update(['agency_id' => $agencyId]);
        DB::table('user_target_earnings')->insert([
            'user_id' => $owner->id, 'user_agency_id' => $agencyId, 'month' => now()->month, 'year' => now()->year,
            'diamond' => '120 / 500', 'earning_usd' => 7.5, 'agency_earning_usd' => 1, 'period_type' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // another month and another agency: not this report's
        DB::table('user_target_earnings')->insert([
            'user_id' => $owner->id, 'user_agency_id' => $agencyId, 'month' => now()->subMonthNoOverflow()->month, 'year' => now()->subMonthNoOverflow()->year,
            'diamond' => '900 / 500', 'earning_usd' => 50, 'agency_earning_usd' => 1, 'period_type' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $req = Request::create('/api/v2/history-data-agency', 'POST', ['month' => now()->month, 'year' => now()->year]);
        $req->setUserResolver(fn () => $owner);
        $rows = json_decode((new AgencyDataSearch())->fetchData($req)->toResponse($req)->getContent(), true)['data'];

        $this->assertCount(1, $rows);
        $this->assertSame($owner->id, $rows[0]['id']);
        $this->assertSame(7.5, $rows[0]['total_used'], 'the host\'s dollars of the month');
        $this->assertSame(120, $rows[0]['diamonds'], 'the received half of the month row\'s "received / target"');
    }

    public function test_a_host_with_no_row_this_month_shows_zero(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id]);
        $owner->update(['agency_id' => $agencyId]);

        $owner->refresh();
        $this->assertNull($owner->userSalary);
        $this->assertSame(0, $owner->month_diamond);
    }
}
