<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use App\Helpers\Common;
use App\Models\Admin;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\TestCase;

/**
 * Urgent finding #1, fifth adversarial review, 2026-09-24: closeOpenTiered
 * WindowsForLadderChange() had no window scope at all - measured, an already
 * open row from a PAST monthly window (July, while the clock stood in
 * September) and a row under a period_type the panel no longer even uses
 * (daily) were BOTH closed by a ladder edit that has nothing to do with
 * either, and neither is ever found again: HostEarningsService::
 * reopenableClosedRow() only ever looks inside the (month, year,
 * period_type, period_start) the CURRENT instance was built for, and
 * nothing builds an instance anchored at a window that has already ended
 * just to revisit it.
 *
 * THE FIX proven here: the close is scoped to period_type = AgencyTarget
 * Period::type() (the currently configured type) AND period_start matching
 * AgencyTargetPeriod::bounds(now()) - only the window actually open right
 * now, under the ladder actually changing right now.
 */
class TargetLadderCloseIsScopedToTheCurrentWindowTest extends TestCase
{
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;

    private ?int $adminId = null;
    private array $hostIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'target_generations', 'admin_users', 'admin_role_users', 'user_target_earnings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $this->purgeTargetsTable();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        DB::table('user_target_earnings')->whereIn('user_id', $this->hostIds)->delete();
        DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY)->delete();
        DB::table('admin_role_users')->where('user_id', $this->adminId ?? 0)->delete();
        DB::table('admin_users')->where('id', $this->adminId ?? 0)->delete();

        $this->purgeTargetsTable();

        parent::tearDown();
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_scope_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154 scope',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->adminId = $id;

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public function test_a_row_from_a_past_window_and_a_row_under_a_different_period_type_are_left_alone(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        DB::table('settings')->updateOrInsert(
            ['key' => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY],
            ['value' => TargetPeriod::MONTHLY]
        );
        \Illuminate\Support\Facades\Cache::forget(\Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY);

        TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0,
            'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());

        $julyHost = User::factory()->create();
        $dailyHost = User::factory()->create();
        $currentHost = User::factory()->create();
        $this->hostIds = [$julyHost->id, $dailyHost->id, $currentHost->id];

        // A JULY monthly row, still open (the host's window was never
        // closed out by the month-end job for some other reason - not this
        // test's concern; what matters is it predates the CURRENT window).
        $julyRowId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $julyHost->id, 'month' => 7, 'year' => 2026,
            'period_type' => TargetPeriod::MONTHLY, 'period_start' => '2026-07-01', 'period_end' => '2026-07-31',
            'user_agency_id' => 0, 'is_finished' => 0, 'earning_usd' => 5.00,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // A DAILY row from before the panel switched to monthly - same
        // calendar day as "now", different period_type entirely.
        $dailyRowId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $dailyHost->id, 'month' => 9, 'year' => 2026,
            'period_type' => TargetPeriod::DAILY, 'period_start' => '2026-09-18', 'period_end' => '2026-09-18',
            'user_agency_id' => 0, 'is_finished' => 0, 'earning_usd' => 3.00,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // The row that actually belongs to the window a ladder edit right
        // now must settle - THIS is the only one allowed to close.
        $currentRowId = DB::table('user_target_earnings')->insertGetId([
            'user_id' => $currentHost->id, 'month' => 9, 'year' => 2026,
            'period_type' => TargetPeriod::MONTHLY, 'period_start' => '2026-09-01', 'period_end' => '2026-09-30',
            'user_agency_id' => 0, 'is_finished' => 0, 'earning_usd' => 1.00,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = $this->adminWithRole('administrator');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::forever('host_agency', 1);

        $this->addLevelOnTheTargetPage($admin, (int) 5000, self::oldPercentInDollars(5000, 50), self::oldPercentInDollars(5000, 20), (int) 0, (int) 0)->assertRedirect()->assertSessionHasNoErrors();

        $july = DB::table('user_target_earnings')->where('id', $julyRowId)->first();
        $daily = DB::table('user_target_earnings')->where('id', $dailyRowId)->first();
        $current = DB::table('user_target_earnings')->where('id', $currentRowId)->first();

        $this->assertSame(0, (int) $july->is_finished, 'THE FIX: a row from a PAST window must never be touched by a ladder edit happening now');
        $this->assertSame(0, (int) $daily->is_finished, 'THE FIX: a row under a period_type that is not even configured any more must never be touched');
        $this->assertSame(1, (int) $current->is_finished, 'sanity: the row that actually belongs to the current window must still close');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, $current->closed_by);
    }
}
