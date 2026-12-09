<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Host Earnings page contract (owner 2026-08-19, userTarget merge):
 *
 *  (1) Default view = CURRENT month/year and achievers only (earning_usd > 0):
 *      a zero-earning_usd row and a last-month achiever row must not render.
 *  (2) The user card drops the Special ID chip on this page and shows the
 *      agency name as a subtitle instead (adminUserCard showSpecialId:false,
 *      subtitle from the eager-loaded agency).
 *  (3) The retired Hosts Target page 301s here — both the top-level
 *      admin/userTarget resource uri and the nested admin/ag/userTarget.
 *
 * Runs against the real meow_qa_test MySQL schema (encore grids + the User
 * model's global scopes don't behave on sqlite); rows are isolated per test
 * via DatabaseTransactions + a unique agency used as the grid filter.
 */
class HostEarningsPageTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('host-earnings grid tests need the meow_qa_test MySQL schema.');
        }
        foreach (['users', 'agencies', 'user_target_earnings', 'ips'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        Cache::flush();
        // web-agency-feature middleware gate.
        Cache::put('host_agency', 1);

        $this->loginAsAdministrator();
    }

    /**
     * Platform admin the way PaymentCoinsRechargeCenterTest builds one:
     * type='employee' (AuthenticateWeb logs out anything else on /admin/*),
     * 'administrator' role slug so can('*') short-circuits MainController's
     * gates, and a wildcard permission row for encore's route middleware.
     */
    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-he-actor-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-HE',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function insertAgency(string $name): int
    {
        $row = [
            'name'       => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        foreach (['app_owner_id' => 0, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'coins' => 0] as $col => $val) {
            if (Schema::hasColumn('agencies', $col)) {
                $row[$col] = $val;
            }
        }

        return DB::table('agencies')->insertGetId($row);
    }

    private function insertHostWithSalary(int $agencyId, string $name, float $earning_usd, int $month, int $year): User
    {
        $host = User::factory()->create([
            'name'      => $name,
            'type_user' => \Modules\AgencyApp\Support\UserHostType::HOST,
            'agency_id' => $agencyId,
        ]);

        // Raw insert: the UserEarningsObserver aggregation is not under test.
        DB::table('user_target_earnings')->insert([
            'user_id'        => $host->id,
            'user_agency_id' => $agencyId,
            'earning_usd'        => $earning_usd,
            'month'          => $month,
            'year'           => $year,
            'hours'          => '10 / 5',
            'days'           => '20 / 15',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        return $host;
    }

    public function test_default_view_shows_only_current_month_achievers(): void
    {
        $agencyName = 'QA-HE-AG-' . uniqid();
        $agencyId = $this->insertAgency($agencyName);

        $achiever  = 'QA-HE-ACHIEVER-' . uniqid();
        $zeroHost  = 'QA-HE-ZERO-' . uniqid();
        $lastMonth = 'QA-HE-LASTMONTH-' . uniqid();

        $prev = now()->subMonthNoOverflow();
        $this->insertHostWithSalary($agencyId, $achiever, 120.50, now()->month, now()->year);
        $this->insertHostWithSalary($agencyId, $zeroHost, 0, now()->month, now()->year);
        $this->insertHostWithSalary($agencyId, $lastMonth, 300, $prev->month, $prev->year);

        // Scope to our unique agency so pre-existing meow_qa_test rows can't
        // paginate ours away or fake an absence.
        $response = $this->get('admin/host-earnings?user_agency_id=' . $agencyId);

        $response->assertOk();
        $response->assertSee($achiever);
        $response->assertDontSee($zeroHost);
        $response->assertDontSee($lastMonth);
    }

    public function test_month_filter_overrides_the_current_month_default(): void
    {
        $agencyId = $this->insertAgency('QA-HE-AG-' . uniqid());

        $prev = now()->subMonthNoOverflow();
        $lastMonth = 'QA-HE-LASTMONTH-' . uniqid();
        $this->insertHostWithSalary($agencyId, $lastMonth, 300, $prev->month, $prev->year);

        $response = $this->get(sprintf(
            'admin/host-earnings?user_agency_id=%d&month=%d&year=%d',
            $agencyId, $prev->month, $prev->year
        ));

        $response->assertOk();
        $response->assertSee($lastMonth);
    }

    public function test_user_card_drops_special_id_and_carries_agency_subtitle(): void
    {
        $agencyName = 'QA-HE-AG-' . uniqid();
        $agencyId = $this->insertAgency($agencyName);
        $this->insertHostWithSalary($agencyId, 'QA-HE-CARD-' . uniqid(), 50, now()->month, now()->year);

        $response = $this->get('admin/host-earnings?user_agency_id=' . $agencyId);

        $response->assertOk();
        $response->assertDontSee('Special:');
        $response->assertSee('auc-subtitle', false);
        $response->assertSee($agencyName);
    }

    public function test_retired_user_target_uris_301_to_host_earnings(): void
    {
        $this->get('admin/userTarget')
            ->assertStatus(301)
            ->assertRedirectContains('admin/host-earnings');

        $this->get('admin/userTarget/5')
            ->assertStatus(301)
            ->assertRedirectContains('admin/host-earnings');

        $this->get('admin/ag/userTarget')
            ->assertStatus(301)
            ->assertRedirectContains('admin/host-earnings');
    }
}
