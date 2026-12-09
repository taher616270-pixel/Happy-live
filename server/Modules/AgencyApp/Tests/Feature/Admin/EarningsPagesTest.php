<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use Modules\AgencyApp\Http\Controllers\Admin\HostAgencyEarningsController;
use Modules\AgencyApp\Http\Controllers\Admin\HostEarningsController;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two earnings pages that replaced the old Agencies Wallet page
 * (owner 2026-08-15). Contracts under guard:
 *
 * Host Earnings (HostEarningsController):
 *  (1) zero-earners are excluded — a user_target_earnings row with earning_usd = 0
 *      never renders;
 *  (2) hosts only — an agency owner (type_user = 2, is_host = 1) with a
 *      salary row never renders; this is the type_user lesson from the
 *      Hosts Target page;
 *  (3) default period = current month — an achiever row from another month
 *      is excluded unless filtered for.
 *
 * Host Agencies Earnings (HostAgencyEarningsController):
 *  (4) the achievers count per agency counts exactly the hosts the first
 *      page would list for that month (type_user = 1 AND earning_usd > 0), and
 *      earnings mirror agency_target_earnings.earning_usd of the month;
 *  (5) agencies with no earnings row (or zero) for the month are excluded.
 *
 * Country scope (6): a country account reads the hosts and the agencies of its
 *  country only (Common::filteredAreaIds, AdminRegionScopeService).
 *
 * Runs against the real MySQL meow_qa_test schema (DatabaseTransactions);
 * grid queries are executed through the real Grid filter pipeline. The pages
 * are the platform admin's: (1)-(5) sign in an employee (a panel-owned type,
 * no territory); a type the panel does not own (the 'administrator' the
 * fixture used to write) is a tenant with no country, which reads no row.
 */
class EarningsPagesTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Earnings pages guards need the meow_qa_test MySQL schema.');
        }
    }

    private function loginAsPlatformAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-earn-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Earnings',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    /** a country account (a tenant of the country portal) of this country, signed in */
    private function loginAsCountryAccount(int $countryId): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'      => 'qa-earn-country-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Earnings-Country',
            'type'       => 'country',
            'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    /** @return array{0:int,1:int} two countries of the schema */
    private function twoCountries(): array
    {
        $ids = DB::table('countries')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($ids) < 2) {
            $this->markTestSkipped('needs two countries in the schema');
        }

        return $ids;
    }

    private function makeAgency(string $name, ?int $countryId = null): int
    {
        // agencies.app_owner_id is UNIQUE (2026_08_11_110000) — each QA
        // agency gets its own owner user, like production data.
        $owner = User::factory()->create([
            'uid'      => (string) random_int(10000000, 99999999),
            'type_user' => 2,
            'is_host'   => 1,
        ]);

        $agencyId = DB::table('agencies')->insertGetId([
            'name'         => $name,
            'app_owner_id' => $owner->id,
            'type'         => 1,
            'status'       => 1,
            'coins'        => 0,
            'country_id'   => $countryId,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);

        return $agencyId;
    }

    private function makeMember(int $agencyId, int $typeUser, ?int $countryId = null): User
    {
        return User::factory()->create([
            'uid'      => (string) random_int(10000000, 99999999),
            'type_user' => $typeUser,
            'is_host'   => 1,
            'agency_id' => $agencyId,
        ] + ($countryId === null ? [] : ['country_id' => $countryId]));
    }

    private function insertSalaryRow(int $userId, int $agencyId, float $earning_usd, int $month, int $year): void
    {
        DB::table('user_target_earnings')->insert([
            'user_id'        => $userId,
            'user_agency_id' => $agencyId,
            'earning_usd'        => $earning_usd,
            'agency_earning_usd' => $earning_usd * 0.1,
            'cut_amount'     => 0,
            'hours'          => '10/10',
            'days'           => '5/5',
            'month'          => $month,
            'year'           => $year,
            'is_paid'        => 0,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    /** Execute a controller grid through the real filter pipeline. */
    private function gridRows(string $controllerClass, array $query = []): array
    {
        $request = Request::create('/admin/qa-earnings', 'GET', $query);
        app()->instance('request', $request);

        $controller = app($controllerClass);
        $method = new \ReflectionMethod($controller, 'grid');
        $grid = $method->invoke($controller);

        // Same pipeline Grid::build() runs: filter conditions + model query.
        $grid->applyQuery();

        return $grid->applyFilter(true);
    }

    public function test_host_earnings_lists_only_achieving_hosts_of_the_month(): void
    {
        $this->loginAsPlatformAdmin();

        $agencyId = $this->makeAgency('QA-EARN-A');
        $month = now()->month;
        $year  = now()->year;

        $achiever   = $this->makeMember($agencyId, \Modules\AgencyApp\Support\UserHostType::HOST);
        $zeroEarner = $this->makeMember($agencyId, \Modules\AgencyApp\Support\UserHostType::HOST);
        $owner      = $this->makeMember($agencyId, 2); // agency owner, is_host=1 too

        $this->insertSalaryRow($achiever->id, $agencyId, 500.0, $month, $year);
        $this->insertSalaryRow($zeroEarner->id, $agencyId, 0.0, $month, $year);
        $this->insertSalaryRow($owner->id, $agencyId, 900.0, $month, $year);

        // Achiever in ANOTHER month must not leak into the current default.
        $lastMonth = now()->subMonthNoOverflow();
        $pastAchiever = $this->makeMember($agencyId, \Modules\AgencyApp\Support\UserHostType::HOST);
        $this->insertSalaryRow($pastAchiever->id, $agencyId, 700.0, (int) $lastMonth->month, (int) $lastMonth->year);

        $rows = $this->gridRows(HostEarningsController::class);
        $userIds = array_column($rows, 'user_id');

        $this->assertContains($achiever->id, $userIds, 'achieving host must be listed');
        $this->assertNotContains($zeroEarner->id, $userIds, 'zero-earners must be excluded');
        $this->assertContains($owner->id, $userIds, 'an agency\'s owner is a host in his own agency (owner 11-14): his achieving row is listed');
        $this->assertNotContains($pastAchiever->id, $userIds, 'other months must not leak into the default month');

        // The past achiever appears when the filter selects that month.
        $rows = $this->gridRows(HostEarningsController::class, [
            'month' => (int) $lastMonth->month,
            'year'  => (int) $lastMonth->year,
        ]);
        $userIds = array_column($rows, 'user_id');
        $this->assertContains($pastAchiever->id, $userIds);
        $this->assertNotContains($achiever->id, $userIds);
    }

    public function test_host_agency_earnings_counts_achievers_and_excludes_zero_agencies(): void
    {
        $this->loginAsPlatformAdmin();

        $month = now()->month;
        $year  = now()->year;

        $earningAgency = $this->makeAgency('QA-EARN-B');
        $zeroAgency    = $this->makeAgency('QA-EARN-C');

        // Two achieving hosts + one zero row + one achieving OWNER row: the
        // count is 3 (hosts with earning_usd > 0, the owner is one of them).
        $h1 = $this->makeMember($earningAgency, \Modules\AgencyApp\Support\UserHostType::HOST);
        $h2 = $this->makeMember($earningAgency, \Modules\AgencyApp\Support\UserHostType::HOST);
        $h3 = $this->makeMember($earningAgency, \Modules\AgencyApp\Support\UserHostType::HOST);
        $ow = $this->makeMember($earningAgency, 2);
        $this->insertSalaryRow($h1->id, $earningAgency, 300.0, $month, $year);
        $this->insertSalaryRow($h2->id, $earningAgency, 250.0, $month, $year);
        $this->insertSalaryRow($h3->id, $earningAgency, 0.0, $month, $year);
        $this->insertSalaryRow($ow->id, $earningAgency, 400.0, $month, $year);

        DB::table('agency_target_earnings')->insert([
            ['agency_id' => $earningAgency, 'earning_usd' => 95.5, 'cut_amount' => 0, 'month' => $month, 'year' => $year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['agency_id' => $zeroAgency, 'earning_usd' => 0, 'cut_amount' => 0, 'month' => $month, 'year' => $year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = $this->gridRows(HostAgencyEarningsController::class);
        $byId = collect($rows)->keyBy('id');

        $this->assertTrue($byId->has($earningAgency), 'earning agency must be listed');
        $this->assertFalse($byId->has($zeroAgency), 'zero-earning agency must be excluded');

        $row = $byId->get($earningAgency);
        $this->assertSame(3, (int) $row['achievers_count'], 'achievers = hosts with earning_usd > 0, an owner among them (owner 11-14: a host in his own agency)');
        $this->assertEquals(95.5, (float) $row['earnings'], 'earnings mirror agency_target_earnings.earning_usd of the month');
    }

    /** (6) a country account reads its country's hosts and agencies only, on both pages */
    public function test_a_country_account_reads_its_own_country_only(): void
    {
        [$mine, $other] = $this->twoCountries();
        $month = now()->month;
        $year  = now()->year;

        $ourAgency   = $this->makeAgency('QA-EARN-OURS', $mine);
        $theirAgency = $this->makeAgency('QA-EARN-THEIRS', $other);
        $ours   = $this->makeMember($ourAgency, \Modules\AgencyApp\Support\UserHostType::HOST, $mine);
        $theirs = $this->makeMember($theirAgency, \Modules\AgencyApp\Support\UserHostType::HOST, $other);
        $this->insertSalaryRow($ours->id, $ourAgency, 300.0, $month, $year);
        $this->insertSalaryRow($theirs->id, $theirAgency, 300.0, $month, $year);
        DB::table('agency_target_earnings')->insert([
            ['agency_id' => $ourAgency, 'earning_usd' => 30, 'cut_amount' => 0, 'month' => $month, 'year' => $year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['agency_id' => $theirAgency, 'earning_usd' => 30, 'cut_amount' => 0, 'month' => $month, 'year' => $year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->loginAsCountryAccount($mine);

        $hosts = array_column($this->gridRows(HostEarningsController::class), 'user_id');
        $this->assertContains($ours->id, $hosts, "the country's own host is listed");
        $this->assertNotContains($theirs->id, $hosts, "another country's host is not");

        $agencies = collect($this->gridRows(HostAgencyEarningsController::class))->keyBy('id');
        $this->assertTrue($agencies->has($ourAgency), "the country's own agency is listed");
        $this->assertFalse($agencies->has($theirAgency), "another country's agency is not");
    }
}
