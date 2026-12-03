<?php

namespace Modules\Events\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Admin\Controllers\AdminHandleController;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Modules\Events\Http\Actions\EventReportAction;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The "return" button of the event reports: drawn with the panel's kit button (no script of its own; the click sends the button's own
 * data-id and data-type), and it still takes the prize back for real through the panel's one action endpoint: the coins leave the winner,
 * the ledger line is written and the prize row is gone. (Looking right is not enough: the data is asserted.)
 */
class EventReportActionTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    private function superAdmin(): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'erep-' . $suffix, 'password' => bcrypt('x'), 'name' => 'erep', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    private function prize(int $coins, int $userCoins): array
    {
        $winner = User::factory()->create(['type_user' => 0, 'coin_balance' => $userCoins] + (Schema::hasColumn('users', 'is_host') ? ['is_host' => 0] : []) + (Schema::hasColumn('users', 'agency_id') ? ['agency_id' => 0] : []));
        $rewardId = DB::table('rewards')->insertGetId(['type' => 'coins', 'level' => 1, 'target' => (string) $coins, 'created_at' => now(), 'updated_at' => now()]);
        $winnerRow = DB::table('winners')->insertGetId(['weekly_star_id' => 1, 'user_id' => $winner->id, 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('winner_rewards')->insertGetId(['winner_id' => $winnerRow, 'reward_id' => $rewardId, 'type' => 'weekly_star', 'created_at' => now(), 'updated_at' => now()]);

        return [$winner, $id];
    }

    /** the click: the panel's one action endpoint (its policy included), run as a platform administrator */
    private function takeBack(int $id, string $type): void
    {
        $admin = $this->superAdmin();
        $previousGuard = Auth::getDefaultDriver();
        Auth::shouldUse('admin');
        AdminFacade::guard()->login($admin);
        $request = Request::create('/admin/_handle_action_', 'POST', ['_action' => (new EventReportAction())->getCalledClass(), 'id' => $id, 'type' => $type]);
        $this->app->instance('request', $request);

        try {
            $this->assertSame(200, app(AdminHandleController::class)->handleAction($request)->getStatusCode());
        } finally {
            AdminFacade::guard()->logout();
            Auth::shouldUse($previousGuard);
        }
    }

    public function test_the_button_is_a_kit_button_that_carries_its_prize_and_no_script(): void
    {
        $html = (new EventReportAction(42, 'weekly'))->html();

        $this->assertStringContainsString('pnl-btn', $html);
        $this->assertStringContainsString('data-id="42"', $html);
        $this->assertStringContainsString('data-type="weekly"', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_the_click_takes_the_coin_prize_back_from_the_winner_and_removes_the_row(): void
    {
        [$winner, $id] = $this->prize(2000, 5000);

        $this->takeBack($id, 'weekly');

        $this->assertSame(3000, (int) DB::table('users')->where('id', $winner->id)->value('coin_balance'));
        $this->assertSame('weekly_star', DB::table('user_coin_logs')->where('user_id', $winner->id)->orderByDesc('id')->value('type'));
        $this->assertSame(0, DB::table('winner_rewards')->where('id', $id)->count());
    }

    public function test_a_prize_larger_than_the_balance_is_refused_and_left_standing(): void
    {
        [$winner, $id] = $this->prize(5000, 1000);

        $this->takeBack($id, 'weekly');

        $this->assertSame(1000, (int) DB::table('users')->where('id', $winner->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('winner_rewards')->where('id', $id)->count());
    }
}
