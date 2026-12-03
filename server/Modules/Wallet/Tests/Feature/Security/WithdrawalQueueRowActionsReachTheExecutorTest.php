<?php

namespace Modules\Wallet\Tests\Feature\Security;

use App\Admin\Support\HandleActionPolicy;
use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Wallet\Admin\Actions\ApproveWithdrawalAction;
use Modules\Wallet\Admin\Actions\RejectWithdrawalAction;
use Modules\Wallet\Entities\UserWithdrawal;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The approve / reject buttons of the withdrawal queue are row actions. They post to the panel's shared executor (_handle_action_), which
 * runs only the action classes HandleActionPolicy / HandleActionRegistry list. The dollar wallet's provider registers its delete rules
 * with the registry but not these two classes, so the executor refuses them for EVERYONE (platform administrator included) and the queue
 * cannot settle a single request; the detail page's drawer (a plain form post) is the only way left.
 */
class WithdrawalQueueRowActionsReachTheExecutorTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function actAsAdminWith(?string $slug): Admin
    {
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'wdq-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'WDQ', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = $slug === null ? 'administrator' : 'wdq-role-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug);
        if ($slug !== null) {
            $permId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $admin = Admin::find($adminId);
        $this->actingAs($admin, 'admin');
        Auth::shouldUse('admin');

        return $admin;
    }

    private function pendingWithReservation(): int
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        DB::table('users_wallets')->insert(['user_id' => $user->id, 'balance' => 50, 'cut_amount' => 0, 'pending_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('user_withdrawals')->insertGetId([
            'user_id' => $user->id, 'amount' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function runAction(string $action, int $id)
    {
        return $this->postJson('/admin/_handle_action_', [
            '_action' => str_replace('\\', '_', $action), '_model' => str_replace('\\', '_', UserWithdrawal::class), '_key' => $id,
        ]);
    }

    public static function actions(): array
    {
        return [[ApproveWithdrawalAction::class, 'approved'], [RejectWithdrawalAction::class, 'rejected']];
    }

    /** @dataProvider actions */
    public function test_the_policy_lists_the_row_action_for_the_withdrawal_grid(string $action): void
    {
        $this->assertArrayHasKey($action, HandleActionPolicy::actions(), 'the executor does not know this row action: it answers "not rendered by any screen"');
    }

    /** @dataProvider actions */
    public function test_a_platform_admin_settles_a_request_from_the_queue_row(string $action, string $status): void
    {
        $this->actAsAdminWith(null);
        $id = $this->pendingWithReservation();

        $this->runAction($action, $id)->assertOk();

        $this->assertSame($status, DB::table('user_withdrawals')->where('id', $id)->value('status'));
    }

    /** @dataProvider actions */
    public function test_the_edit_slug_is_enough_from_the_queue_row(string $action, string $status): void
    {
        $this->actAsAdminWith('edit-user-withdrawal');
        $id = $this->pendingWithReservation();

        $this->runAction($action, $id)->assertOk();

        $this->assertSame($status, DB::table('user_withdrawals')->where('id', $id)->value('status'));
    }

    /** @dataProvider actions */
    public function test_browse_alone_never_settles_from_the_queue_row(string $action): void
    {
        $this->actAsAdminWith('browse-user-withdrawal');
        $id = $this->pendingWithReservation();

        $this->runAction($action, $id);

        $this->assertSame('pending', DB::table('user_withdrawals')->where('id', $id)->value('status'));
    }
}
