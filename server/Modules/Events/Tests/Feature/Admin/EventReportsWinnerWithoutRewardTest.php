<?php

namespace Modules\Events\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * A winner row whose reward row is gone (reward_id points at nothing) used to answer 500 on the weekly-star report,
 * because the image column read `$this->reward->type` on null. The report shows the row with the default coin image.
 */
class EventReportsWinnerWithoutRewardTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    public function test_weekly_star_report_renders_a_winner_whose_reward_row_is_missing(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-evr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA EVR', 'type' => 'employee',
            ...(Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');

        $winner = $this->fillRow('users', ['name' => 'QAEVR-winner']);
        $missingReward = (int) DB::table('rewards')->max('id') + 1000;
        DB::table('winner_rewards')->insert(['winner_id' => $winner, 'reward_id' => $missingReward, 'type' => 'weekly_star', 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/admin/event-reports?name=weekly_star')->assertOk()->assertSee('coin.png', false);
    }
}
