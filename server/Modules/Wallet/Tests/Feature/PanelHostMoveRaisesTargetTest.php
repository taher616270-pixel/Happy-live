<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The panel action that moves a host (ChangeAgencyAction) closes his term first: HostTermCloser -> HostEarningsService::calculateTarget writes
 * users.target_usd UP, a dollar column, while a panel account is logged in. That is the system's own bookkeeping, not the admin's input, so
 * "an admin adds coins only" (AdminDiamondDollarGuard) must not stop it: the guard judges a panel FORM's write only.
 */
class PanelHostMoveRaisesTargetTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsOtherFeatures;
    use ProvisionsAdminRbac;

    public function test_moving_a_host_by_the_panel_action_under_the_tiered_system_writes_his_target_and_moves_him(): void
    {
        $this->needs(['users.target_usd', 'agencies', 'targets', 'target_generations', 'user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies']);
        if (! class_exists(\Modules\AgencyApp\Entities\TargetGeneration::class)) {
            $this->markTestSkipped('needs the agencies feature');
        }
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        config(['queue.default' => 'null']);
        Cache::flush();
        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', 'zones_coins' => '1000'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Common::forgetSettingCaches($key);
        }
        $rateKey = \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY;
        DB::table('settings')->where('key', $rateKey)->delete();
        DB::table('settings')->insert(['key' => $rateKey, 'value' => '1000']);
        Common::forgetSettingCaches($rateKey);

        $agency = fn () => (int) DB::table('agencies')->insertGetId(['name' => 'QA-PHM-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'status' => 1, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $from = $agency();
        $to = $agency();
        $host = User::factory()->create(['agency_id' => $from, 'type_user' => 1]);
        \Modules\AgencyApp\Entities\UsersJoinedAgency::create([
            'agency_id' => $from, 'user_id' => $host->id, 'type' => \Modules\AgencyApp\Entities\UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => Carbon::now()->copy()->subMonths(2),
        ]);
        \Modules\AgencyApp\Entities\TargetGeneration::startNew([[
            'diamonds' => 1000, 'usd' => 10, 'hours' => 0, 'days' => 0, 'agency_share' => 20, 'app_profit_percentage' => 60, 'db_percentage' => 10,
        ]], Carbon::now()->subHour());
        \Modules\AgencyApp\Entities\MonthlyDiamondReceive::updateOrCreate([
            'user_id' => $host->id, 'agency_id' => $from, 'month' => (int) Carbon::now()->month, 'year' => (int) Carbon::now()->year,
        ], ['monthly_diamond_received' => 3000]);
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $host->id)->value('target_usd'), 'precondition');

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-phm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PHM', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');

        // the action's own handler, the way the panel's endpoint calls it for the clicked row
        $action = new \Modules\AgencyApp\Actions\ChangeAgencyAction();
        $this->assertTrue($action->authorize(Admin::find($adminId), $host));
        $action->handle($host, new \Illuminate\Http\Request(['agency_ids' => $to]));

        $this->assertSame($to, (int) DB::table('users')->where('id', $host->id)->value('agency_id'), 'the host did not move');
        $this->assertGreaterThan(0.0, (float) DB::table('users')->where('id', $host->id)->value('target_usd'), 'the term closing did not write his target: the test no longer reaches calculateTarget');
        Carbon::setTestNow();
    }
}
