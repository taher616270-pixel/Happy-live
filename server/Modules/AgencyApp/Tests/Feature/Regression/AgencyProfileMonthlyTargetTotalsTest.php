<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner decision #20 (2026-09-29): the agency profile's target table used to
 * show only the host's LAST window of the month ($memberTarget->targets->first()),
 * silently narrated by the "Last window: <date>" heading. Fixed to show the
 * MONTH TOTAL, with the individual windows still available (a <details> drill
 * down per row, only rendered when there is more than one).
 *
 * user_diamonds/user_days/target_days/user_hours/target_hours are quantities -
 * summed across the month's windows. next_diamond is a REMAINING figure, not
 * a quantity - summing it would be meaningless (adding "how much is left" from
 * two different windows answers nothing), so it stays the latest window's own
 * value, unchanged from before this card.
 */
class AgencyProfileMonthlyTargetTotalsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    private function signInAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-agency-target-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Agency-Target',
            'type'       => 'employee',
            'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator', ['name' => 'Administrator', 'type' => 'admin']);

        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . uniqid(),
            'slug'        => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at'  => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
        Auth::shouldUse('admin');
    }

    /** Two windows in the same month for one host, the exact shape a shortened target period produces. */
    private function twoWindowsFor(User $host, int $agencyId, int $month, int $year): void
    {
        $rows = [
            ['start' => "{$year}-{$month}-01", 'end' => "{$year}-{$month}-15", 'diamonds' => 100, 'next' => 50, 'days' => 5, 'targetDays' => 15, 'hours' => 10, 'targetHours' => 30],
            ['start' => "{$year}-{$month}-16", 'end' => "{$year}-{$month}-28", 'diamonds' => 200, 'next' => 25, 'days' => 6, 'targetDays' => 13, 'hours' => 12, 'targetHours' => 26],
        ];

        foreach ($rows as $row) {
            DB::table('user_target')->insert([
                'user_id'      => $host->id,
                'agency_id'    => $agencyId,
                'add_month'    => $month,
                'add_year'     => $year,
                'period_type'  => 'daily',
                'period_start' => $row['start'],
                'period_end'   => $row['end'],
                'user_diamonds' => $row['diamonds'],
                'next_diamond'  => $row['next'],
                'user_days'     => $row['days'],
                'target_days'   => $row['targetDays'],
                'user_hours'    => $row['hours'],
                'target_hours'  => $row['targetHours'],
                'created_at'    => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_agency_profile_shows_the_months_total_not_just_the_last_window(): void
    {
        $this->signInAsSuperAdmin();

        $host = User::factory()->create(['name' => 'QA-Host-' . uniqid()]);
        $agencyId = Agency::query()->insertGetId([
            'name' => 'QA-Agency-' . uniqid(),
            'app_owner_id' => $host->id, 'type' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $host->forceFill(['agency_id' => $agencyId])->save();

        $month = (int) now()->month;
        $year = (int) now()->year;
        $this->twoWindowsFor($host, $agencyId, $month, $year);

        $response = $this->get("/admin/agencies/profile/{$agencyId}?tab=target&month={$month}&year={$year}");

        $response->assertOk();
        $html = $response->getContent();

        // Sums: 100+200=300 diamonds, 5+6=11 user_days, 15+13=28 target_days,
        // 10+12=22 user_hours, 30+26=56 target_hours.
        $this->assertStringContainsString('300', $html, 'diamonds must be the MONTH TOTAL (100+200), not just the last window (200)');
        $this->assertStringContainsString('11/28', $html, 'days must sum across windows (5/15 + 6/13 = 11/28)');
        $this->assertStringContainsString('22/56', $html, 'hours must sum across windows (10/30 + 12/26 = 22/56)');

        // next_diamond stays the LATEST window's own value (25), never a sum
        // (50+25=75 would be meaningless for a "remaining" figure).
        $this->assertStringContainsString('25', $html);

        // The per-window drill down must be present and must show BOTH windows.
        $this->assertStringContainsString(__('Windows') . ' (2)', $html, 'the drill down must announce both windows');
    }

    /**
     * Control: a host with exactly one window this month (the ordinary,
     * un-shortened case) must render exactly as before - no drill down, no
     * behaviour change.
     */
    public function test_a_single_window_host_shows_no_drill_down(): void
    {
        $this->signInAsSuperAdmin();

        $host = User::factory()->create(['name' => 'QA-Host-Single-' . uniqid()]);
        $agencyId = Agency::query()->insertGetId([
            'name' => 'QA-Agency-Single-' . uniqid(),
            'app_owner_id' => $host->id, 'type' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $host->forceFill(['agency_id' => $agencyId])->save();

        $month = (int) now()->month;
        $year = (int) now()->year;

        DB::table('user_target')->insert([
            'user_id' => $host->id, 'agency_id' => $agencyId,
            'add_month' => $month, 'add_year' => $year,
            'period_type' => 'monthly',
            'period_start' => "{$year}-{$month}-01", 'period_end' => "{$year}-{$month}-28",
            'user_diamonds' => 500, 'next_diamond' => 10, 'user_days' => 20, 'target_days' => 30,
            'user_hours' => 40, 'target_hours' => 60,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get("/admin/agencies/profile/{$agencyId}?tab=target&month={$month}&year={$year}");

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('500', $html);
        $this->assertStringNotContainsString(__('Windows') . ' (', $html, 'a single-window host must not show a drill down');
    }
}
