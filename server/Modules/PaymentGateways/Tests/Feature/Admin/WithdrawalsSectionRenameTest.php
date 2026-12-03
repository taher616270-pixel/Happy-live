<?php

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\UserWithdrawal;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Withdrawals section rename (owner 2026-08-19): the mislabelled "Salaries"
 * admin section became entity-true "Withdrawals". This locks the contract:
 *
 *  (1) the new canonical URIs resolve — and serve the LIVE UsersWallet queue
 *      (UserWithdrawalController), not the deleted RequestTakeSalary pages;
 *  (2) the legacy URIs 301/redirect to the new ones (bookmarks don't 404),
 *      including the buried old wallet-withdrawal page;
 *  (3) approve is idempotent under the row lock (double-click / two tabs can't
 *      double-cut a wallet) and reject releases the pending hold.
 *
 * Runs against the real meow_qa_test MySQL schema (DatabaseTransactions).
 */
class WithdrawalsSectionRenameTest extends TestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['Wallet', 'AgencyApp'];

    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Withdrawals rename guards need the meow_qa_test MySQL schema.');
        }

        $this->loginAsSuperAdmin();
    }

    protected function tearDown(): void
    {
        // DatabaseTransactions rolls the rows back but NOT the per-key
        // rememberForever cache the settings reads live behind — forget every
        // key these tests touch so no fixture value leaks past the run.
        foreach ([
            'charge_user_to_self', 'charge_user_to_user', 'charge_user_to_agent',
            'charge_agent_to_user', 'charge_agent_to_agent',
            'withdrawal_rate_user_to_agent', 'withdrawal_rate_user_to_user',
            'withdrawal_rate_user_to_self',
            'user_coins', 'shipping_coins', 'all_settings',
        ] as $key) {
            \Illuminate\Support\Facades\Cache::forget($key);
        }
        parent::tearDown();
    }

    private function loginAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-wd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Withdrawals',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        if (!DB::table('admin_role_permissions')
            ->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (!DB::table('users')->where('id', $adminId)->exists()) {
            User::factory()->create([
                'id' => $adminId, 'uid' => (string) random_int(10000000, 99999999),
            ]);
        }

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    /** The legacy salary URIs redirect to the new withdrawal URIs. */
    public function test_legacy_uris_redirect_to_new_ones(): void
    {
        $this->get(admin_url('requests-for-get-salary'))
            ->assertRedirect(admin_url('withdrawal-requests'));
        $this->get(admin_url('requests-for-get-salary-history'))
            ->assertRedirect(admin_url('withdrawal-requests-log'));
        $this->get(admin_url('sallaries_history'))
            ->assertRedirect(admin_url('withdrawals-log'));
    }

    /** The buried old wallet-withdrawal page redirects to the new queue. */
    public function test_wallet_withdrawal_redirects_to_withdrawal_requests(): void
    {
        $this->get(admin_url('wallet-withdrawal'))
            ->assertRedirect(admin_url('withdrawal-requests'));
    }

    /** withdrawal-requests serves the live UsersWallet queue, not the dead page. */
    public function test_withdrawal_requests_serves_users_wallet_queue(): void
    {
        $this->get(admin_url('withdrawal-requests'))
            ->assertOk()
            ->assertSee(__('Withdrawal Requests'));

        $this->get(admin_url('withdrawal-requests-log'))
            ->assertOk()
            ->assertSee(__('Withdrawal Requests Log'));
    }

    private function makePendingWithdrawal(float $balance, float $amount, float $cut = 0): UserWithdrawal
    {
        $user = User::factory()->create([
            'uid' => (string) random_int(10000000, 99999999),
        ]);
        UserWallet::create([
            'user_id'        => $user->id,
            'balance'        => $balance,
            'cut_amount'     => $cut,
            'pending_amount' => $amount, // createWithdrawal parks the amount as pending
        ]);

        return UserWithdrawal::create([
            'user_id' => $user->id,
            'amount'  => $amount,
            'status'  => 'pending',
            'meta'    => [],
        ]);
    }

    /** approve moves the money exactly once; a second call is a clean 400. */
    public function test_approve_is_idempotent(): void
    {
        $withdrawal = $this->makePendingWithdrawal(balance: 500, amount: 100);

        $this->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertStatus(400);

        $wallet = UserWallet::where('user_id', $withdrawal->user_id)->first();
        $this->assertSame('approved', $withdrawal->fresh()->status);
        $this->assertSame('100.00', number_format((float) $wallet->cut_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
    }

    /**
     * A full-balance withdrawal MUST be approvable: the amount is already
     * reserved in pending_amount, so the coverage check releases the hold
     * before comparing (available + amount >= amount).
     */
    public function test_full_balance_withdrawal_is_approvable(): void
    {
        // balance 100, pending 100 => available = 0, but the hold covers it
        $withdrawal = $this->makePendingWithdrawal(balance: 100, amount: 100);

        $this->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $wallet = UserWallet::where('user_id', $withdrawal->user_id)->first();
        $this->assertSame('approved', $withdrawal->fresh()->status);
        $this->assertSame('100.00', number_format((float) $wallet->cut_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
    }

    /** approve with truly insufficient funds returns 400, not a 500. */
    public function test_approve_insufficient_balance_returns_400(): void
    {
        // balance 100 but 60 already cut => releasing the 100 hold still
        // leaves balance - cut = 40 < 100. Wallet drained after the request.
        $withdrawal = $this->makePendingWithdrawal(balance: 100, amount: 100, cut: 60);

        $this->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        $this->assertSame('pending', $withdrawal->fresh()->status);
    }

    /** reject releases the pending hold and marks the request rejected. */
    public function test_reject_releases_pending_amount(): void
    {
        $withdrawal = $this->makePendingWithdrawal(balance: 500, amount: 100);

        $this->post(route('admin.withdrawals.reject', $withdrawal->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $wallet = UserWallet::where('user_id', $withdrawal->user_id)->first();
        $this->assertSame('rejected', $withdrawal->fresh()->status);
        $this->assertSame('0.00', number_format((float) $wallet->cut_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));

        $this->post(route('admin.withdrawals.reject', $withdrawal->id))
            ->assertStatus(400);
    }

    /** The legacy history redirect preserves the query string (?type=0/1). */
    public function test_legacy_history_redirect_keeps_query_string(): void
    {
        $this->get(admin_url('sallaries_history') . '?type=1')
            ->assertRedirect(admin_url('withdrawals-log') . '?type=1');
    }

    /** Admin Payments Log: new title + users/agencies tabs render. */
    public function test_admin_payments_log_page_loads_with_tabs(): void
    {
        $this->get(admin_url('withdrawals-log'))
            ->assertOk()
            ->assertSee(__('Admin Payments Log'))
            ->assertSee('withdrawals-log?type=1', false);
    }
}