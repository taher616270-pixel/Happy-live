<?php

namespace Modules\AgencyApp\Tests\Feature\ApiContract;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\Concerns\AssertsEarningNamePairs;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\TestCase;

/**
 * The agency-target payloads of the phase-4 name contract, on a world with known money (BuildsHostWithTargetsWorld):
 *
 *   POST api/agencies/host-reports   (AgencyService::dailyReport)   user_salary{salary,cut_amount}, window_salary   - the app reads both
 *   GET  api/agency-data             (AgencyService::dataAgency)    total_salary, last_salary, current_salary, host_sallary  - nothing reads them
 *   GET  api/user-agency-information (UserController:849)           total_salary                                          - nothing reads it
 *
 * Every value is pinned to an amount SEEDED here, so an alias that is present but wrong (a default 0, the cut taken off twice, the wrong
 * month) fails. The pairs come from EarningNamesAliasContractTest::ALIASED / RENAMED.
 */
class EarningNamesHostWorldContractTest extends TestCase
{
    use AssertsEarningNamePairs;
    use BuildsHostWithTargetsWorld;
    use DatabaseTransactions;

    private array $world;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);

        $this->world = $this->buildHostWithTargetsWorld();
    }

    private function hostReport(): array
    {
        Sanctum::actingAs($this->world['host']);

        $response = $this->postJson('api/agencies/host-reports', ['month' => $this->world['month'], 'year' => $this->world['year']]);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());

        return $response->json('data');
    }

    public function test_the_host_center_report_carries_both_names_with_the_seeded_earning(): void
    {
        $data = $this->hostReport();

        $this->assertArrayHasKey('user_salary', $data, 'old container stays');
        $this->assertArrayHasKey('user_target_earning', $data, 'new container next to it');
        $this->assertAliased('user_salary.salary', $data);
        $this->assertAliased('user_salary.window', $data);

        $this->assertEqualsWithDelta(self::HOST_EARNING, $data['user_target_earning']['target_earning'], 0.0001, 'the month\'s earning, the seeded row');
        $this->assertEqualsWithDelta(self::HOST_EARNING, $data['window_target_earning'], 0.0001, 'a monthly window is the month');
        $this->assertSame((int) self::HOST_CUT, $data['user_target_earning']['cut_amount'], 'the cut sits in the same container under both names');
    }

    public function test_the_host_center_report_of_a_host_without_a_row_still_carries_every_key(): void
    {
        DB::table($this->earningNames()['user_table'])->where('user_id', $this->world['host']->id)->delete();

        $data = $this->hostReport();

        $this->assertArrayHasKey('user_target_earning', $data);
        $this->assertAliased('user_salary.salary', $data);
        $this->assertAliased('user_salary.window', $data);
        $this->assertSame(0.0, (float) $data['user_target_earning']['target_earning'], 'nothing earned is 0, never a missing key (the app calls toDouble without a guard)');
    }

    public function test_the_agency_dashboard_totals_are_renamed_with_their_seeded_amounts(): void
    {
        Sanctum::actingAs($this->world['owner']);

        $data = $this->getJson('api/agency-data')->assertOk()->json('data');

        foreach (['total_salary', 'last_salary', 'current_salary', 'host_sallary'] as $old) {
            $this->assertAliased('agency_data.' . $old, $data);
        }
        $this->assertEqualsWithDelta(self::AGENCY_WALLET, $data['total_target_earning'], 0.0001, 'the agency\'s available wallet');
        $this->assertEqualsWithDelta(self::AGENCY_LAST_EARNING, $data['last_month_target_earning'], 0.0001, 'last month, unpaid, no cut');
        // current_target_earning: this agency's month, earning minus cut (#515: it used to sum the whole table). The scoped amounts are pinned by
        // tests/Feature/Phase4Money/AgencyCardMoneyTest with another agency's rows in the way.
        $this->assertEqualsWithDelta(self::AGENCY_EARNING - self::AGENCY_CUT, $data['current_target_earning'], 0.0001, 'this month, net of the cut');
        $this->assertEqualsWithDelta(self::HOST_EARNING, $data['host_target_earning'], 0.0001, 'the hosts\' earnings, summed');
        $this->assertEqualsWithDelta(self::HOST_AGENCY_SHARE, $data['host_percentage'], 0.0001, 'the untouched neighbour is still the agency share');
    }

    public function test_the_owner_summary_total_is_renamed_with_the_month_of_the_query(): void
    {
        Sanctum::actingAs($this->world['owner']);

        $data = $this->getJson('api/user-agency-information?month=' . $this->world['month'] . '&year=' . $this->world['year']);
        $this->assertSame(200, $data->getStatusCode(), substr($data->getContent(), 0, 600));
        $data = $data->json('data');

        $this->assertAliased('user_agency_information.total_salary', $data);
        $this->assertEqualsWithDelta(self::HOST_EARNING, $data['total_target_earning'], 0.0001);
        $this->assertSame((int) floor(self::AGENCY_EARNING - self::AGENCY_CUT), (int) $data['agency_target'], 'the neighbour key is unchanged');

        $other = $this->getJson('api/user-agency-information?month=1&year=2000')->assertOk()->json('data');
        $this->assertEquals(0, $other['total_target_earning'], 'another month sums nothing');
    }

    public function test_the_world_is_what_the_assertions_assume(): void
    {
        $n = $this->earningNames();

        $this->assertSame(1, DB::table($n['user_table'])->where('user_id', $this->world['host']->id)->count(), 'one open earning row for the host');
        $this->assertSame(2, DB::table($n['agency_table'])->where('agency_id', $this->world['agency']->id)->count(), 'this month and last month');
        $this->assertSame($this->world['agency']->id, (int) $this->world['owner']->agency_id);
        $this->assertSame($this->world['owner']->id, (int) $this->world['agency']->app_owner_id);
    }
}
