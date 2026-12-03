<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A withdrawal request is created only by WalletHelper::createWithdrawal (it reserves the amount) and settled only by approve/reject.
 * The generic resource routes (create/edit/store/update/destroy) let a panel account write the amount, user or status of a request,
 * or add one nothing was reserved for, and approve then cut what the ROW said: pending_amount went negative (Adam, 10-12).
 * Every generic write is refused now, and the wallet and the row are exactly as they were.
 */
class WithdrawalFormStatusReadOnlyTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'wf-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'WF', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        Auth::shouldUse('admin');
        app('cache')->put('host_agency', 1);
    }

    /** a user whose wallet holds 100 with 10 reserved for one pending request of 10 */
    private function reserved(): array
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        DB::table('users_wallets')->insert(['user_id' => $user->id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('user_withdrawals')->insertGetId(['user_id' => $user->id, 'amount' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return [$user->id, $id];
    }

    private function snapshot(int $userId): array
    {
        return [
            DB::table('user_withdrawals')->where('user_id', $userId)->orderBy('id')->get(['id', 'user_id', 'amount', 'status'])->map(fn ($r) => (array) $r)->all(),
            (array) DB::table('users_wallets')->where('user_id', $userId)->first(['balance', 'cut_amount', 'pending_amount']),
        ];
    }

    public function test_editing_the_amount_of_a_pending_request_is_refused_and_approve_cuts_only_what_was_reserved(): void
    {
        [$userId, $id] = $this->reserved();
        $before = $this->snapshot($userId);

        $this->put('/admin/withdrawal-requests/' . $id, ['user_id' => $userId, 'amount' => '1000', 'status' => 'approved', '_token' => csrf_token()])->assertStatus(403);
        $this->assertSame($before, $this->snapshot($userId), 'the request was edited through the generic form');

        $this->postJson('/admin/wallet/withdrawals/' . $id . '/approve', ['_token' => csrf_token()]);
        $wallet = $this->snapshot($userId)[1];
        $this->assertEquals(10, $wallet['cut_amount'], 'approve cut something other than what was reserved');
        $this->assertEquals(0, $wallet['pending_amount']);
    }

    public function test_a_hand_made_request_for_a_user_with_nothing_reserved_is_refused(): void
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        DB::table('users_wallets')->insert(['user_id' => $user->id, 'balance' => 0, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->post('/admin/withdrawal-requests', ['user_id' => $user->id, 'amount' => '5000', 'status' => 'pending', '_token' => csrf_token()])->assertStatus(403);

        $this->assertSame(0, DB::table('user_withdrawals')->where('user_id', $user->id)->count());
    }

    public function test_deleting_a_request_is_refused_pending_or_settled(): void
    {
        [$userId, $id] = $this->reserved();
        $settled = (int) DB::table('user_withdrawals')->insertGetId(['user_id' => $userId, 'amount' => 5, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->snapshot($userId);

        foreach ([$id, $settled] as $target) {
            $this->delete('/admin/withdrawal-requests/' . $target, ['_token' => csrf_token()])->assertStatus(403);
        }

        $this->assertSame($before, $this->snapshot($userId), 'a request was deleted through the generic route');
    }

    public function test_the_create_and_edit_pages_are_closed_and_the_grid_offers_neither(): void
    {
        [, $id] = $this->reserved();

        $this->get('/admin/withdrawal-requests/create')->assertStatus(403);
        $this->get('/admin/withdrawal-requests/' . $id . '/edit')->assertStatus(403);

        $html = $this->get('/admin/withdrawal-requests')->getContent();
        $this->assertStringContainsString('Modules_Wallet_Admin_Actions_ApproveWithdrawalAction', $html, 'precondition: the queue rendered with its approve row action');
        $this->assertStringNotContainsString('withdrawal-requests/create', $html);
        $this->assertStringNotContainsString('/edit', $html);
    }

    public function test_reject_still_settles_and_releases_the_reservation(): void
    {
        [$userId, $id] = $this->reserved();

        $this->postJson('/admin/wallet/withdrawals/' . $id . '/reject', ['_token' => csrf_token()]);

        $this->assertSame('rejected', (string) DB::table('user_withdrawals')->where('id', $id)->value('status'));
        $this->assertEquals(0, $this->snapshot($userId)[1]['pending_amount']);
    }
}
